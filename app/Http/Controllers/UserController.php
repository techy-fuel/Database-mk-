<?php

namespace App\Http\Controllers;

use App\Models\AuditLog;
use App\Models\Branch;
use App\Models\Department;
use App\Models\User;
use App\Policies\UserPolicy;
use App\Support\AccessScope;
use App\Support\Permissions;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Rules\Password;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response;
use Spatie\Permission\Models\Role;

class UserController extends Controller
{
    public function index(Request $request): Response
    {
        $filters = $request->validate([
            'search' => ['nullable', 'string', 'max:100'],
            'status' => ['nullable', Rule::in(['active', 'inactive'])],
            'role' => ['nullable', 'string', 'max:100'],
            'sort' => ['nullable', Rule::in(['name', 'email', 'last_login_at'])],
            'direction' => ['nullable', Rule::in(['asc', 'desc'])],
        ]);

        $users = User::query()->with(['roles.permissions', 'permissions', 'scopes'])
            ->when($filters['search'] ?? null, function ($q, $term) {
                $like = '%'.addcslashes($term, '%_\\').'%';
                $q->where(fn ($w) => $w->where('name', 'like', $like)->orWhere('email', 'like', $like));
            })
            ->when($filters['status'] ?? null, fn ($q, $s) => $q->where('is_active', $s === 'active'))
            ->when($filters['role'] ?? null, fn ($q, $r) => $q->whereHas('roles', fn ($w) => $w->where('name', $r)))
            ->orderBy($filters['sort'] ?? 'name', $filters['direction'] ?? 'asc')->orderBy('id')
            ->paginate(20)->withQueryString()
            ->through(fn (User $u) => [
                ...$u->only('id', 'name', 'email', 'is_active', 'last_login_at'),
                'two_factor' => $u->two_factor_confirmed_at !== null,
                'roles' => $u->roles->pluck('name'),
                'manageable' => $request->user()->can('manage', $u),
            ]);

        return Inertia::render('Users/Index', [
            'users' => $users,
            'filters' => (object) $filters,
            'roles' => Role::orderBy('id')->pluck('name'),
        ]);
    }

    public function create(Request $request): Response
    {
        return $this->form($request, null);
    }

    public function edit(Request $request, User $user): Response
    {
        Gate::authorize('manage', $user);

        return $this->form($request, $user);
    }

    public function store(Request $request): RedirectResponse
    {
        $data = $this->validated($request, null);

        DB::transaction(function () use ($data) {
            $user = new User(['name' => $data['name'], 'email' => $data['email'], 'password' => $data['password']]);
            $user->forceFill(['is_active' => $data['is_active'], 'must_change_password' => true])->save();
            $this->syncAccess($user, $data);
            AuditLog::record('user.created', $user, null, $this->snapshot($user));
        });

        return redirect()->route('users.index')->with('success', 'userCreated');
    }

    public function update(Request $request, User $user): RedirectResponse
    {
        Gate::authorize('manage', $user);
        $data = $this->validated($request, $user);

        DB::transaction(function () use ($request, $user, $data) {
            // Two administrators may be switching each other off at this very moment. The second one is checked again.
            User::whereKey([$user->id, $request->user()->id])->orderBy('id')->lockForUpdate()->get();
            $actor = $request->user()->fresh();
            abort_unless($actor?->is_active && Gate::forUser($actor)->allows('manage', $user->refresh()), 403);
            $old = $this->snapshot($user);
            $user->fill(['name' => $data['name'], 'email' => $data['email']]);
            $user->forceFill(['is_active' => $data['is_active']]);
            $passwordReset = filled($data['password'] ?? null);
            if ($passwordReset) {
                $user->forceFill(['password' => $data['password'], 'must_change_password' => true]);
            }
            $user->save();
            $this->syncAccess($user, $data);

            $new = $this->snapshot($user->refresh());
            if ($old !== $new) {
                AuditLog::record('user.updated', $user, $old, $new);
            }
            if ($passwordReset) {
                AuditLog::record('user.password_reset_by_admin', $user);
            }
            if ($passwordReset || ! $user->is_active) {
                $user->endSessions();
            }
        });

        return redirect()->route('users.index')->with('success', 'saved');
    }

    /** For a user who lost their phone. They must enrol again if their access requires it. */
    public function resetTwoFactor(User $user): RedirectResponse
    {
        Gate::authorize('manage', $user);
        $user->forceFill(['two_factor_secret' => null, 'two_factor_recovery_codes' => null, 'two_factor_confirmed_at' => null])->save();
        $user->endSessions();
        AuditLog::record('user.two_factor_reset_by_admin', $user);

        return back()->with('success', 'twoFactorReset');
    }

    private function form(Request $request, ?User $user): Response
    {
        $scope = AccessScope::for($request->user());

        return Inertia::render('Users/Form', [
            'user' => $user ? [
                ...$user->only('id', 'name', 'email', 'is_active'),
                'two_factor' => $user->two_factor_confirmed_at !== null,
                'roles' => $user->roles->pluck('name'),
                'scopes' => $user->scopes->map->only('department_id', 'branch_id'),
            ] : null,
            'roles' => $this->grantableRoles($request->user()),
            'departments' => $scope->departments(Department::query())->orderBy('sort_order')->get(['id', 'name_ur', 'name_en']),
            'branches' => $scope->branches(Branch::query())->orderBy('sort_order')->get(['id', 'name_ur', 'name_en']),
        ]);
    }

    /** @return list<array{name: string, unrestricted: bool}> */
    private function grantableRoles(User $actor): array
    {
        return Role::with('permissions')->orderBy('id')->get()
            ->filter(fn (Role $r) => UserPolicy::covers($actor, $r->permissions->pluck('name')))
            ->map(fn (Role $r) => [
                'name' => $r->name,
                'unrestricted' => $r->permissions->contains('name', Permissions::PEOPLE_VIEW_ALL),
            ])->values()->all();
    }

    private function validated(Request $request, ?User $user): array
    {
        $data = $request->validate([
            'name' => ['required', 'string', 'max:255'],
            'email' => ['required', 'string', 'lowercase', 'email', 'max:255', Rule::unique('users')->ignore($user)],
            'password' => [$user ? 'nullable' : 'required', 'string', Password::defaults()],
            'is_active' => ['required', 'boolean'],
            'roles' => ['required', 'array', 'min:1'],
            'roles.*' => ['string', Rule::in(array_column($this->grantableRoles($request->user()), 'name'))],
            'scopes' => ['present', 'array', 'max:200'],
            'scopes.*.department_id' => ['nullable', 'integer', 'exists:departments,id'],
            'scopes.*.branch_id' => ['nullable', 'integer', 'exists:branches,id'],
        ]);

        $data['scopes'] = collect($data['scopes'])
            ->map(fn ($s) => ['department_id' => $s['department_id'] ?? null, 'branch_id' => $s['branch_id'] ?? null])
            ->unique(fn ($s) => $s['department_id'].'-'.$s['branch_id'])->values();

        if ($data['scopes']->contains(fn ($s) => $s['department_id'] === null && $s['branch_id'] === null)) {
            throw ValidationException::withMessages(['scopes' => __('messages.empty_scope')]);
        }
        if (! UserPolicy::reaches($request->user(), $data['scopes'])) {
            throw ValidationException::withMessages(['scopes' => __('messages.outside_scope')]);
        }

        return $data;
    }

    private function syncAccess(User $user, array $data): void
    {
        $user->syncRoles($data['roles']);
        $user->scopes()->delete();
        $user->scopes()->createMany($data['scopes']->all());
    }

    private function snapshot(User $user): array
    {
        return [
            ...$user->only('name', 'email', 'is_active'),
            'roles' => $user->roles()->orderBy('id')->pluck('name')->all(),
            'scopes' => $user->scopes()->orderBy('department_id')->orderBy('branch_id')
                ->get()->map->only('department_id', 'branch_id')->all(),
        ];
    }
}
