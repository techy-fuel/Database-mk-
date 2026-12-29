<?php

namespace Tests\Feature;

use App\Models\Branch;
use App\Models\Person;
use App\Models\User;
use Inertia\Testing\AssertableInertia as Page;
use Tests\TestCase;

class PeopleScopeTest extends TestCase
{
    private int $mine;

    private int $other;

    private User $user;

    protected function setUp(): void
    {
        parent::setUp();
        $this->mine = $this->department('darul-ifta')->id;
        $this->other = $this->department('al-khalil-welfare')->id;
        $this->user = $this->departmentUser([['department_id' => $this->mine]]);
    }

    public function test_another_departments_person_does_not_exist_for_the_user(): void
    {
        $hidden = $this->addPerson($this->admin(), ['department_id' => $this->other, 'registration_no' => 'X-1', 'full_name' => 'Hidden One']);
        $student = $hidden->studentRecords->first();
        $this->actingAs($this->user);

        foreach (['', '?search=hidden', '?search=X-1', "?department={$this->other}", '?category=student'] as $query) {
            $this->get("/people$query")->assertInertia(fn (Page $p) => $p->has('people.data', 0));
        }
        $this->get("/people/{$hidden->id}")->assertNotFound();
        $this->get("/people/{$hidden->id}/edit")->assertNotFound();
        $this->put("/people/{$hidden->id}", $this->personForm())->assertNotFound();
        $this->post("/people/{$hidden->id}/employment", ['kind' => 'staff', 'designation' => 'x', 'department_id' => $this->mine])->assertNotFound();
        $this->put("/people/{$hidden->id}/students/{$student->id}/status", ['status' => 'suspended'])->assertNotFound();
        $this->get('/dashboard')->assertInertia(fn (Page $p) => $p->where('counts.students', 0));
        $this->assertSame('Hidden One', $hidden->fresh()->full_name);
    }

    public function test_user_cannot_place_anyone_outside_their_scope(): void
    {
        $this->actingAs($this->user);
        foreach ([[], ['record' => 'employment', 'kind' => 'staff', 'designation' => 'x'], ['record' => 'association', 'association_type' => 'x']] as $record) {
            $this->post('/people', $this->personForm([...$record, 'department_id' => $this->other]))->assertSessionHasErrors('department_id');
        }
        $this->post('/people', $this->personForm(['record' => 'association', 'association_type' => 'x', 'department_id' => null, 'branch_id' => null]))->assertSessionHasErrors('department_id');
        $this->assertSame(0, Person::count());

        $person = $this->addPerson($this->user);
        $url = "/people/{$person->id}/students/{$person->studentRecords->first()->id}/move";
        $this->post($url, ['department_id' => $this->other, 'branch_id' => $this->markaz()->id, 'reason' => 'transferred', 'starts_on' => '2026-02-01'])->assertSessionHasErrors('department_id');
    }

    /** Somebody in two departments: each sees the person, but only its own part. */
    public function test_records_from_other_departments_are_left_out(): void
    {
        $person = $this->addPerson($this->admin());
        $this->post("/people/{$person->id}/employment", ['kind' => 'staff', 'designation' => 'Secret post', 'department_id' => $this->other, 'branch_id' => $this->markaz()->id])->assertSessionHasNoErrors();
        $job = $person->employmentRecords()->first();

        $this->actingAs($this->user)->get("/people/{$person->id}")->assertDontSee('Secret post')->assertInertia(fn (Page $p) => $p->has('jobs', 0)->has('students', 1));
        $this->get('/people')->assertDontSee('Secret post')->assertInertia(fn (Page $p) => $p->has('people.data.0.records', 1));
        $this->get('/people?category=staff')->assertInertia(fn (Page $p) => $p->has('people.data', 0));
        $this->put("/people/{$person->id}/employment/{$job->id}", ['kind' => 'staff', 'designation' => 'x', 'department_id' => $this->mine])->assertNotFound();
    }

    public function test_former_department_keeps_sight_but_cannot_change(): void
    {
        $person = $this->addPerson($this->admin());
        $student = $person->studentRecords->first();
        $this->post("/people/{$person->id}/students/{$student->id}/move", ['department_id' => $this->other, 'branch_id' => $this->markaz()->id, 'reason' => 'transferred', 'starts_on' => '2026-02-01'])->assertSessionHasNoErrors();

        $this->actingAs($this->user)->get("/people/{$person->id}")->assertOk()
            ->assertInertia(fn (Page $p) => $p->where('manageable', false)->has('students.0.enrollments', 1)->where('students.0.enrollments.0.department_id', $this->mine));
        $this->put("/people/{$person->id}", $this->personForm())->assertNotFound();
        $this->get('/dashboard')->assertInertia(fn (Page $p) => $p->where('counts.students', 0));
    }

    public function test_department_at_one_branch_only(): void
    {
        $branch = Branch::firstWhere('code', 'madrasatur-rasheed');
        $branch->departments()->attach($this->mine);
        $here = $this->addPerson($this->admin());
        $there = $this->addPerson($this->admin(), ['branch_id' => $branch->id, 'different_person' => true]);

        $this->actingAs($this->departmentUser([['department_id' => $this->mine, 'branch_id' => $branch->id]]));
        $this->get('/people')->assertInertia(fn (Page $p) => $p->has('people.data', 1)->where('people.data.0.id', $there->id));
        $this->get("/people/{$here->id}")->assertNotFound();
    }
}
