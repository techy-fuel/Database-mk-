<?php

namespace Tests\Feature;

use App\Models\AcademicSession;
use App\Models\AuditLog;
use App\Models\Branch;
use App\Models\Course;
use App\Models\CustomField;
use App\Models\Department;
use Database\Seeders\DatabaseSeeder;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;
use Tests\TestCase;

class SetupTest extends TestCase
{
    public function test_every_list_opens_and_unknown_does_not(): void
    {
        $this->actingAs($this->admin());
        foreach (['departments', 'branches', 'courses', 'classes', 'sessions', 'cities', 'fields'] as $type) {
            $this->get("/setup/$type")->assertOk();
        }
        $this->get('/setup/users')->assertNotFound();
        $this->post('/setup/users', [])->assertNotFound();
    }

    public function test_department_can_be_linked_renamed_and_switched_off(): void
    {
        $d = $this->department('darul-ifta');
        $ids = Branch::orderBy('id')->take(2)->pluck('id')->all();
        $data = ['name_ur' => $d->name_ur, 'name_en' => 'Test English', 'code' => $d->code, 'is_active' => false, 'branch_ids' => $ids];
        $this->actingAs($this->admin())->put("/setup/departments/{$d->id}", $data)->assertRedirect()->assertSessionHasNoErrors();

        $this->assertSame($ids, $d->branches()->orderBy('branches.id')->pluck('branches.id')->all());
        $this->assertFalse($d->fresh()->is_active);
        $this->assertSame('Test English', AuditLog::latest('id')->first()->new_values['name_en']);

        $this->seed(DatabaseSeeder::class);
        $this->assertSame('Test English', $d->fresh()->name_en);
        $this->assertSame(2, $d->branches()->count());
    }

    public function test_courses_classes_and_sessions(): void
    {
        $this->actingAs($this->admin());
        $dept = $this->department('darul-ifta')->id;
        $this->post('/setup/courses', ['name_en' => '', 'name_ur' => '', 'is_active' => true, 'department_id' => $dept])->assertSessionHasErrors('name_ur');
        $this->post('/setup/courses', ['name_en' => 'A', 'is_active' => true, 'department_id' => $dept])->assertSessionHasNoErrors();
        $course = Course::first();
        $this->put("/setup/courses/{$course->id}", ['name_en' => 'A', 'is_active' => true, 'department_id' => $dept + 1])->assertSessionHasErrors('department_id');
        $this->post('/setup/classes', ['name_en' => 'C', 'is_active' => true, 'course_id' => $course->id, 'branch_id' => $this->markaz()->id])->assertSessionHasNoErrors();

        foreach (['1447', '1448'] as $i => $hijri) {
            $this->post('/setup/sessions', ['name' => "S$i", 'hijri_label' => $hijri, 'starts_on' => "202$i-01-01", 'ends_on' => "202$i-12-01", 'is_current' => true])->assertSessionHasNoErrors();
        }
        $this->assertSame(['S1'], AcademicSession::where('is_current', true)->pluck('name')->all());
    }

    public function test_field_type_is_fixed_once_used(): void
    {
        $field = CustomField::create(['name_en' => 'F', 'data_type' => 'text']);
        $this->addPerson($this->admin(), ['custom' => [$field->id => 'abc']]);
        $data = ['name_en' => 'F', 'data_type' => 'number', 'is_active' => true, 'is_required' => false];
        $this->put("/setup/fields/{$field->id}", $data)->assertSessionHasErrors('data_type');
        $this->put("/setup/fields/{$field->id}", [...$data, 'data_type' => 'text', 'is_active' => false])->assertSessionHasNoErrors();
    }

    /** An installation from Phase 1 gains the new permissions without losing its own choices. */
    public function test_upgrade_grants_only_new_permissions(): void
    {
        Permission::where('name', 'like', 'people.%')->where('name', '!=', 'people.view-all')->delete();
        $role = Role::findByName('department_user');
        $role->revokePermissionTo('organisation.view');

        $this->seed(DatabaseSeeder::class);
        $this->assertEqualsCanonicalizing(['people.view', 'people.manage', 'events.view', 'reports.view'], $role->fresh()->permissions->pluck('name')->all());
        $this->assertSame(22, Department::count());
        $this->assertSame(7, Branch::count());
    }
}
