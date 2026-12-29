<?php

namespace App\Http\Controllers;

use App\Models\Branch;
use App\Models\Department;
use App\Support\AccessScope;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

class OrganisationController extends Controller
{
    private const COLUMNS = ['id', 'code', 'name_ur', 'name_en', 'is_active'];

    public function index(Request $request): Response
    {
        $scope = AccessScope::for($request->user());

        return Inertia::render('Organisation/Index', [
            'departments' => $scope->departments(Department::query())->orderBy('sort_order')->get(self::COLUMNS),
            'branches' => $scope->branches(Branch::query())->orderByDesc('is_main')->orderBy('sort_order')->get([...self::COLUMNS, 'is_main']),
        ]);
    }

    public function department(Request $request, Department $department): Response
    {
        $scope = AccessScope::for($request->user());
        abort_unless($scope->departments(Department::whereKey($department->id))->exists(), 403);

        return Inertia::render('Organisation/Show', [
            'unit' => $department->only(self::COLUMNS),
            'related' => $scope->branches($department->branches()->getQuery())->get(['branches.id', 'name_ur', 'name_en']),
        ]);
    }
}
