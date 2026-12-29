<?php

namespace App\Http\Controllers;

use App\Models\Branch;
use App\Models\Department;
use App\Models\LoginHistory;
use App\Models\User;
use App\Support\AccessScope;
use App\Support\Permissions;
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

        return Inertia::render('Dashboard', [
            'counts' => array_filter([
                'departments' => $organisation ? $scope->departments(Department::query())->where('is_active', true)->count() : null,
                'branches' => $organisation ? $scope->branches(Branch::query())->where('is_active', true)->count() : null,
                'users' => $user->can(Permissions::USERS_VIEW) ? User::where('is_active', true)->count() : null,
            ], fn ($value) => $value !== null),
            'signIns' => LoginHistory::where('user_id', $user->id)->latest('id')->limit(5)
                ->get(['id', 'event', 'ip', 'occurred_at']),
        ]);
    }
}
