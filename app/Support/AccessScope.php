<?php

namespace App\Support;

use App\Models\User;
use Closure;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Query\Builder as QueryBuilder;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/**
 * Decides whose records a user may reach. Lists, exports, reports and single-record
 * checks must all go through this class so they cannot disagree.
 *
 * A scope row with both columns set means that department AT that branch.
 * With one column set it means the whole department, or the whole branch.
 * No rows means no access, unless the user holds people.view-all.
 */
final class AccessScope
{
    /** @param Collection<int, object{department_id: ?int, branch_id: ?int}> $rows */
    private function __construct(private readonly bool $unrestricted, private readonly Collection $rows) {}

    public static function for(User $user): self
    {
        $all = $user->can(Permissions::PEOPLE_VIEW_ALL);

        return new self($all, $all ? collect() : DB::table('user_scopes')
            ->where('user_id', $user->id)->get(['department_id', 'branch_id']));
    }

    /** For lists of names that are not personal, such as departments. Never for people. */
    public static function everything(): self
    {
        return new self(true, collect());
    }

    public function allows(?int $departmentId, ?int $branchId): bool
    {
        return $this->unrestricted || $this->rows->contains(
            fn ($row) => ($row->department_id === null || $row->department_id === $departmentId)
                && ($row->branch_id === null || $row->branch_id === $branchId)
        );
    }

    /** Limit any query whose table has department and branch columns. */
    public function apply(Builder $query, string $departmentColumn = 'department_id', string $branchColumn = 'branch_id'): Builder
    {
        if ($this->unrestricted) {
            return $query;
        }

        return $this->restrict($query, fn (Builder $q) => $this->matchRows($q, $departmentColumn, $branchColumn));
    }

    /** The same limit for a plain subquery that the caller fully controls. */
    public function limit(QueryBuilder $query, string $departmentColumn, string $branchColumn): QueryBuilder
    {
        return $this->unrestricted ? $query
            : $query->where(fn (QueryBuilder $q) => $this->matchRows($q, $departmentColumn, $branchColumn));
    }

    /**
     * People with at least one record in scope. With $current, only their latest enrolment and
     * open appointments count: a department keeps sight of students who moved on, but
     * may no longer change them. A department keeps its graduates, who have nowhere else to move to.
     */
    public function people(Builder $query, bool $current = false): Builder
    {
        if ($this->unrestricted) {
            return $query;
        }

        return $this->restrict($query, fn (Builder $q) => $q
            ->whereIn('people.id', $this->limit(PersonSearch::enrollments($current), 'e.department_id', 'e.branch_id')->select('s.person_id'))
            ->orWhereIn('people.id', $this->limit(PersonSearch::appointments('employment_records', $current), 'department_id', 'branch_id')->select('person_id'))
            ->orWhereIn('people.id', $this->limit(PersonSearch::appointments('person_associations', $current), 'department_id', 'branch_id')->select('person_id'))
            ->orWhereIn('people.id', $this->limit(DB::table('graduations'), 'department_id', 'branch_id')->select('person_id')));
    }

    private function matchRows(Builder|QueryBuilder $outer, string $departmentColumn, string $branchColumn): void
    {
        $outer->whereRaw('1 = 0');
        foreach ($this->rows as $row) {
            $outer->orWhere(function (Builder|QueryBuilder $inner) use ($row, $departmentColumn, $branchColumn) {
                if ($row->department_id !== null) {
                    $inner->where($departmentColumn, $row->department_id);
                }
                if ($row->branch_id !== null) {
                    $inner->where($branchColumn, $row->branch_id);
                }
            });
        }
    }

    /** Departments the user may see: assigned directly, or offered at a branch assigned whole. */
    public function departments(Builder $query): Builder
    {
        return $this->unit($query, 'department_id', 'branch_id');
    }

    /** Branches the user may see: assigned directly, or offering a department assigned whole. */
    public function branches(Builder $query): Builder
    {
        return $this->unit($query, 'branch_id', 'department_id');
    }

    private function unit(Builder $query, string $own, string $other): Builder
    {
        if ($this->unrestricted) {
            return $query;
        }

        $direct = $this->rows->pluck($own)->filter()->all();
        $viaOther = $this->rows->whereNull($own)->pluck($other)->filter()->all();

        $id = $query->qualifyColumn('id');

        return $this->restrict($query, fn (Builder $q) => $q
            ->whereIn($id, $direct)
            ->orWhereIn($id, DB::table('branch_department')->whereIn($other, $viaOther)->select($own)));
    }

    /**
     * Added as a global scope, not a plain where: Laravel then groups every other condition,
     * so an orWhere before or after this call cannot reach outside the limit.
     */
    private function restrict(Builder $query, Closure $conditions): Builder
    {
        return $query->withGlobalScope('access', fn (Builder $q) => $q->where($conditions));
    }
}
