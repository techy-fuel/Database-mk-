<?php

namespace Tests\Feature;

use App\Models\Branch;
use App\Models\Department;
use App\Models\UserScope;
use App\Support\AccessScope;
use Illuminate\Database\QueryException;
use Inertia\Testing\AssertableInertia as Page;
use Tests\TestCase;

class AccessScopeTest extends TestCase
{
    public function test_department_user_is_refused_another_departments_data(): void
    {
        [$mine, $other] = Department::orderBy('id')->take(2)->get();
        $user = $this->departmentUser([['department_id' => $mine->id]]);

        $this->actingAs($user)->get("/organisation/departments/{$mine->id}")->assertOk();
        $this->actingAs($user)->get("/organisation/departments/{$other->id}")->assertForbidden();
        $this->actingAs($user)->get('/organisation')->assertInertia(fn (Page $p) => $p
            ->has('departments', 1)->where('departments.0.id', $mine->id)->has('branches', 1)->where('branches.0.code', 'markaz'));
    }

    public function test_user_without_scope_rows_sees_nothing(): void
    {
        $this->actingAs($this->departmentUser())->get('/organisation')
            ->assertInertia(fn (Page $p) => $p->has('departments', 0)->has('branches', 0));
    }

    public function test_administrator_sees_everything(): void
    {
        $this->actingAs($this->admin())->get('/organisation')
            ->assertInertia(fn (Page $p) => $p->has('departments', 22)->has('branches', 7)->where('branches.0.is_main', true));
        $this->get('/dashboard')->assertInertia(fn (Page $p) => $p->where('counts.branches', 6));
    }

    public function test_each_scope_shape_limits_records_correctly(): void
    {
        [$d1, $d2] = Department::orderBy('id')->take(2)->pluck('id');
        [$b1, $b2] = Branch::orderBy('id')->take(2)->pluck('id');
        foreach ([$d1, $d2] as $d) {
            Department::find($d)->branches()->attach([$b1, $b2]);
        }
        // user_scopes doubles as a table with department and branch columns to filter.
        $holder = $this->departmentUser([
            ['department_id' => $d1, 'branch_id' => $b1], ['department_id' => $d1, 'branch_id' => $b2],
            ['department_id' => $d2, 'branch_id' => $b1], ['department_id' => $d2, 'branch_id' => $b2],
        ]);

        $cases = [
            'department at branch' => [[['department_id' => $d1, 'branch_id' => $b1]], [[$d1, $b1]]],
            'whole department' => [[['department_id' => $d1]], [[$d1, $b1], [$d1, $b2]]],
            'whole branch' => [[['branch_id' => $b2]], [[$d1, $b2], [$d2, $b2]]],
            'two rows' => [[['department_id' => $d1, 'branch_id' => $b1], ['department_id' => $d2, 'branch_id' => $b2]], [[$d1, $b1], [$d2, $b2]]],
            'none' => [[], []],
        ];
        foreach ($cases as $label => [$rows, $expected]) {
            $scope = AccessScope::for($this->departmentUser($rows));
            $seen = $scope->apply(UserScope::where('user_id', $holder->id))->orderBy('id')->get()
                ->map(fn ($r) => [$r->department_id, $r->branch_id])->all();
            $this->assertSame($expected, $seen, $label);

            foreach ([[$d1, $b1], [$d1, $b2], [$d2, $b1], [$d2, $b2]] as $pair) {
                $this->assertSame(in_array($pair, $expected), $scope->allows(...$pair), "$label: list and single check disagree");
            }
        }
    }

    public function test_scope_filter_cannot_be_widened_by_other_conditions(): void
    {
        $holder = $this->departmentUser([['department_id' => Department::first()->id]]);
        $scope = AccessScope::for($this->departmentUser());

        $this->assertSame(0, $scope->apply(UserScope::where('user_id', $holder->id)->orWhere('user_id', $holder->id))->count());
        $this->assertSame(0, $scope->apply(UserScope::query())->orWhere('user_id', $holder->id)->count());
    }

    public function test_database_rejects_an_empty_scope_row(): void
    {
        $this->expectException(QueryException::class);
        $this->departmentUser([['department_id' => null, 'branch_id' => null]]);
    }
}
