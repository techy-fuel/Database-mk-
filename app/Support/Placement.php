<?php

namespace App\Support;

use App\Models\AcademicSession;
use App\Models\Branch;
use App\Models\Course;
use App\Models\Department;
use App\Models\SchoolClass;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/** Where a person can be placed: the choices offered on forms, and the check that a choice is allowed. */
final class Placement
{
    public const RULES = [
        'department_id' => ['required', 'integer', 'exists:departments,id'],
        'branch_id' => ['required', 'integer', 'exists:branches,id'],
        'course_id' => ['nullable', 'integer', 'exists:courses,id'],
        'class_id' => ['nullable', 'integer', 'exists:classes,id'],
        'academic_session_id' => ['nullable', 'integer', 'exists:academic_sessions,id'],
    ];

    /** Lists for filters and forms. Forms leave out inactive entries themselves. */
    public static function options(AccessScope $scope): array
    {
        $names = ['id', 'name_ur', 'name_en', 'is_active'];
        $departments = $scope->departments(Department::query())->orderBy('sort_order')->get($names);
        $pairs = DB::table('branch_department')->get(['department_id', 'branch_id'])
            ->filter(fn ($p) => $scope->allows($p->department_id, $p->branch_id))->values();
        $branches = $scope->branches(Branch::query())->orderByDesc('is_main')->orderBy('sort_order')->get([...$names, 'is_main']);

        return [
            'departments' => $departments,
            'branches' => $branches,
            'pairs' => $pairs,
            'courses' => Course::whereIn('department_id', $departments->pluck('id'))->orderBy('id')->get([...$names, 'department_id']),
            'classes' => self::classes($departments, $branches),
            'sessions' => AcademicSession::orderByDesc('starts_on')->get(['id', 'name', 'hijri_label', 'is_current']),
        ];
    }

    private static function classes(Collection $departments, Collection $branches): Collection
    {
        return SchoolClass::whereIn('branch_id', $branches->pluck('id'))
            ->whereIn('course_id', Course::whereIn('department_id', $departments->pluck('id'))->select('id'))
            ->orderBy('id')->get(['id', 'name_ur', 'name_en', 'is_active', 'course_id', 'branch_id']);
    }

    /** @return array<string, ?int> the enrolment columns */
    public static function check(AccessScope $scope, array $data): array
    {
        $place = array_map(fn ($v) => $v === null ? null : (int) $v,
            array_replace(array_fill_keys(array_keys(self::RULES), null), array_intersect_key($data, self::RULES)));

        self::inScope($scope, $place['department_id'], $place['branch_id']);
        self::unless(DB::table('branch_department')->where(['department_id' => $place['department_id'], 'branch_id' => $place['branch_id']])->exists(),
            'branch_id', 'not_offered');
        self::unless($place['course_id'] === null || Course::whereKey($place['course_id'])->where('department_id', $place['department_id'])->exists(),
            'course_id', 'wrong_course');
        self::unless($place['class_id'] === null || SchoolClass::whereKey($place['class_id'])
            ->where(['course_id' => $place['course_id'], 'branch_id' => $place['branch_id']])->exists(), 'class_id', 'wrong_class');

        return $place;
    }

    public static function inScope(AccessScope $scope, ?int $departmentId, ?int $branchId): void
    {
        self::unless($scope->allows($departmentId, $branchId), 'department_id', 'outside_scope');
    }

    private static function unless(bool $valid, string $field, string $message): void
    {
        if (! $valid) {
            throw ValidationException::withMessages([$field => __("messages.$message")]);
        }
    }
}
