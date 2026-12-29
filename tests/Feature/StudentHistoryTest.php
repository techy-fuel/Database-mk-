<?php

namespace Tests\Feature;

use App\Models\AcademicSession;
use App\Models\AuditLog;
use App\Models\Course;
use App\Models\Person;
use App\Models\SchoolClass;
use App\Models\StudentRecord;
use Illuminate\Database\QueryException;
use Tests\TestCase;

class StudentHistoryTest extends TestCase
{
    private Person $person;

    private StudentRecord $student;

    protected function setUp(): void
    {
        parent::setUp();
        $this->person = $this->addPerson($this->admin());
        $this->student = $this->person->studentRecords->first();
    }

    private function act(string $method, string $path, array $data)
    {
        return $this->$method("/people/{$this->person->id}/students/{$this->student->id}$path", $data);
    }

    private function place(string $department, array $more = []): array
    {
        return ['department_id' => $this->department($department)->id, 'branch_id' => $this->markaz()->id, ...$more];
    }

    public function test_transfer_and_promotion_keep_history(): void
    {
        $dept = $this->department('darul-ifta')->id;
        $course = Course::create(['department_id' => $dept, 'name_en' => 'Course']);
        $class = SchoolClass::create(['course_id' => $course->id, 'branch_id' => $this->markaz()->id, 'name_en' => 'Year 1']);
        $session = AcademicSession::create(['name' => '2026', 'starts_on' => '2026-01-01', 'ends_on' => '2026-12-31']);

        $this->act('post', '/move', $this->place('al-khalil-welfare', ['reason' => 'transferred', 'starts_on' => '2026-02-01']))->assertSessionHasNoErrors();
        $this->act('post', '/move', $this->place('darul-ifta', ['reason' => 'promoted', 'starts_on' => '2026-03-01', 'course_id' => $course->id, 'class_id' => $class->id, 'academic_session_id' => $session->id]))->assertSessionHasNoErrors();

        $history = $this->student->enrollments()->reorder('id')->get();
        $this->assertSame([['2026-01-10', '2026-02-01', 'transferred'], ['2026-02-01', '2026-03-01', 'promoted'], ['2026-03-01', null, null]],
            $history->map(fn ($e) => [$e->starts_on->toDateString(), $e->ends_on?->toDateString(), $e->end_reason])->all());
        $this->assertSame($class->id, $history[2]->class_id);
        $this->assertSame(1, AuditLog::where('action', 'student.transferred')->count());
    }

    public function test_correction_changes_the_open_enrolment_only(): void
    {
        $this->act('post', '/move', $this->place('al-khalil-welfare', ['reason' => 'correction', 'starts_on' => '2026-01-05']))->assertSessionHasNoErrors();
        $this->assertSame(1, $this->student->enrollments()->count());
        $this->assertSame($this->department('al-khalil-welfare')->id, $this->student->enrollments()->first()->department_id);
    }

    public function test_impossible_moves_are_refused(): void
    {
        $other = Course::create(['department_id' => $this->department('al-khalil-welfare')->id, 'name_en' => 'Other']);
        $class = SchoolClass::create(['course_id' => $other->id, 'branch_id' => $this->markaz()->id, 'name_en' => 'C']);
        $move = ['reason' => 'promoted', 'starts_on' => '2026-02-01'];

        $this->act('post', '/move', $this->place('darul-ifta', [...$move, 'starts_on' => '2025-01-01']))->assertSessionHasErrors('starts_on');
        $this->act('post', '/move', $this->place('darul-ifta', [...$move, 'course_id' => $other->id]))->assertSessionHasErrors('course_id');
        $this->act('post', '/move', $this->place('darul-ifta', [...$move, 'class_id' => $class->id]))->assertSessionHasErrors('class_id');
        $this->assertSame(1, $this->student->enrollments()->count());
    }

    public function test_leaving_closes_the_enrolment_and_can_be_undone(): void
    {
        $this->act('put', '/status', ['status' => 'left'])->assertSessionHasErrors('date');
        $this->act('put', '/status', ['status' => 'left', 'date' => '2026-05-01', 'leaving_reason' => 'Moved away'])->assertSessionHasNoErrors();
        $this->assertSame(['left', '2026-05-01'], [$this->student->fresh()->status, $this->student->enrollments()->first()->ends_on->toDateString()]);
        $this->act('post', '/move', $this->place('darul-ifta', ['reason' => 'promoted', 'starts_on' => '2026-06-01']))->assertSessionHasErrors('reason');

        $this->act('put', '/status', ['status' => 'active'])->assertSessionHasNoErrors();
        $this->assertNull($this->student->enrollments()->first()->ends_on);
        $this->assertNull($this->student->fresh()->left_on);
    }

    public function test_readmission_is_a_second_record(): void
    {
        $this->act('put', '/status', ['status' => 'graduated', 'date' => '2026-05-01'])->assertSessionHasNoErrors();
        $this->post("/people/{$this->person->id}/students", $this->place('al-khalil-welfare', ['starts_on' => '2026-06-01']))->assertSessionHasNoErrors();
        $this->assertSame(['active', 'graduated'], $this->person->studentRecords()->pluck('status')->all());
    }

    public function test_database_refuses_two_open_enrolments(): void
    {
        $this->expectException(QueryException::class);
        $this->student->enrollments()->create($this->place('darul-ifta', ['starts_on' => '2026-02-01']));
    }
}
