<?php

namespace App\Http\Controllers;

use App\Models\AudienceSegment;
use App\Models\Branch;
use App\Models\Campaign;
use App\Models\Department;
use App\Models\Event;
use App\Models\ImportBatch;
use App\Models\LoginHistory;
use App\Models\Person;
use App\Models\User;
use App\Support\AccessScope;
use App\Support\Permissions;
use App\Support\ServerHealth;
use App\Support\Statistics;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

class DashboardController extends Controller
{
    public function __invoke(Request $request): Response
    {
        $user = $request->user();
        $scope = AccessScope::for($user);
        $organisation = $user->can(Permissions::ORGANISATION_VIEW);
        $people = $user->can(Permissions::PEOPLE_VIEW);
        $statistics = new Statistics($scope);
        $count = fn (array $filters) => $people ? $statistics->count($filters) : null;

        return Inertia::render('Dashboard', [
            'counts' => array_filter([
                ...$this->waiting($user),
                'people' => $count([]),
                'students' => $count(['category' => 'student', 'status' => 'active']),
                'former' => $count(['category' => 'former']),
                'alumni' => $count(['category' => 'graduate']),
                'teachers' => $count(['category' => 'teacher', 'status' => 'active']),
                'staff' => $count(['category' => 'staff', 'status' => 'active']),
                'departments' => $organisation ? $scope->departments(Department::query())->where('is_active', true)->count() : null,
                'branches' => $organisation ? $scope->branches(Branch::query())->where(['is_active' => true, 'is_main' => false])->count() : null,
                'users' => $user->can(Permissions::USERS_VIEW) ? User::where('is_active', true)->count() : null,
            ], fn ($value) => $value !== null),
            // Only for administrators, and only on the live server: development copies have no backups.
            'health' => app()->isProduction() && $user->can(Permissions::ROLES_MANAGE)
                ? array_map(fn ($problem) => __("messages.health_$problem"), ServerHealth::problems()) : [],
            // The page appears first; the charts follow.
            'charts' => $people ? Inertia::defer(fn () => [
                'department' => $statistics->byUnit('department'), 'branch' => $statistics->byUnit('branch'),
                'city' => $statistics->cities(), 'graduation' => $statistics->graduations(),
            ]) : null,
            'recent' => $people ? $scope->people(Person::query())->latest('id')->limit(5)->get(['id', 'full_name', 'created_at']) : null,
            'imports' => $people && $user->can(Permissions::IMPORTS_CREATE) ? ImportBatch::visibleTo($user)
                ->withCount(['records', 'records as saved_count' => fn ($q) => $q->whereIn('status', ['imported', 'updated'])])->latest('id')->limit(5)->get()
                ->map(fn (ImportBatch $b) => $b->only('id', 'original_name', 'status', 'records_count', 'saved_count', 'created_at')) : null,
            'campaigns' => $user->can(Permissions::CAMPAIGNS_MANAGE) ? array_values(Statistics::campaigns(latest: 5)) : null,
            'events' => $user->can(Permissions::EVENTS_VIEW) ? Event::where('status', 'planned')->where('starts_at', '>=', now()->startOfDay())
                ->orderBy('starts_at')->limit(5)->get()->map(fn (Event $e) => [...$e->only('id', 'title', 'location'), 'starts_at' => $e->starts_at->format('Y-m-d\TH:i')]) : null,
            'signIns' => LoginHistory::where('user_id', $user->id)->latest('id')->limit(5)
                ->get(['id', 'event', 'ip', 'occurred_at']),
        ]);
    }

    /** Shown only when something is waiting for this person's decision. */
    private function waiting(User $user): array
    {
        return ! $user->can(Permissions::CAMPAIGNS_MANAGE) || ! $user->can(Permissions::CAMPAIGNS_APPROVE) ? [] : [
            'campaigns' => Campaign::whereIn('status', ['submitted', 'paused'])->count() ?: null,
            'audiences' => AudienceSegment::where('is_active', true)->whereNull('approved_at')->count() ?: null,
        ];
    }
}
