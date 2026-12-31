<?php

namespace App\Http\Controllers;

use App\Models\AudienceSegment;
use App\Models\Branch;
use App\Models\Campaign;
use App\Models\Department;
use App\Models\Event;
use App\Models\LoginHistory;
use App\Models\User;
use App\Support\AccessScope;
use App\Support\Permissions;
use App\Support\PersonSearch;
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
        $people = fn (string $category) => $user->can(Permissions::PEOPLE_VIEW)
            ? PersonSearch::query($scope, ['category' => $category, 'status' => 'active'])->count() : null;

        return Inertia::render('Dashboard', [
            'counts' => array_filter([
                'students' => $people('student'),
                'teachers' => $people('teacher'),
                'staff' => $people('staff'),
                'alumni' => $user->can(Permissions::PEOPLE_VIEW) ? PersonSearch::query($scope, ['category' => 'graduate'])->count() : null,
                'departments' => $organisation ? $scope->departments(Department::query())->where('is_active', true)->count() : null,
                'branches' => $organisation ? $scope->branches(Branch::query())->where(['is_active' => true, 'is_main' => false])->count() : null,
                ...$this->waiting($user),
                'users' => $user->can(Permissions::USERS_VIEW) ? User::where('is_active', true)->count() : null,
            ], fn ($value) => $value !== null),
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
