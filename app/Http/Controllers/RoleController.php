<?php

namespace App\Http\Controllers;

use App\Models\AuditLog;
use App\Policies\UserPolicy;
use App\Support\Permissions;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Inertia\Inertia;
use Inertia\Response;
use Spatie\Permission\Models\Role;

class RoleController extends Controller
{
    public function index(): Response
    {
        return Inertia::render('Roles/Index', [
            'permissions' => Permissions::all(),
            'roles' => Role::with('permissions')->withCount('users')->orderBy('id')->get()->map(fn (Role $r) => [
                'id' => $r->id,
                'name' => $r->name,
                'users' => $r->users_count,
                'locked' => $r->name === Permissions::ADMINISTRATION,
                'permissions' => $r->permissions->pluck('name'),
            ]),
        ]);
    }

    public function store(Request $request): RedirectResponse
    {
        $data = $request->validate(['name' => ['required', 'string', 'max:60', Rule::unique('roles')]]);

        DB::transaction(function () use ($data) {
            $role = Role::create(['name' => $data['name'], 'guard_name' => 'web']);
            AuditLog::record('role.created', $role, null, ['name' => $role->name]);
        });

        return back()->with('success', 'saved');
    }

    public function update(Request $request, Role $role): RedirectResponse
    {
        // Administration always holds everything, so access can never be configured away.
        abort_if($role->name === Permissions::ADMINISTRATION, 403);

        $data = $request->validate([
            'permissions' => ['present', 'array'],
            'permissions.*' => ['string', Rule::in(Permissions::all())],
        ]);
        $old = $role->permissions()->orderBy('name')->pluck('name')->all();
        abort_unless(UserPolicy::covers($request->user(), [...$old, ...$data['permissions']]), 403);

        DB::transaction(function () use ($role, $data, $old) {
            $role->syncPermissions($data['permissions']);
            $new = $role->permissions()->orderBy('name')->pluck('name')->all();
            if ($old !== $new) {
                AuditLog::record('role.permissions_changed', $role, ['permissions' => $old], ['permissions' => $new]);
            }
        });

        return back()->with('success', 'saved');
    }
}
