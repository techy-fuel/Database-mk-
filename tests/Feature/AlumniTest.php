<?php

namespace Tests\Feature;

use App\Models\AuditLog;
use App\Models\Event;
use App\Models\Graduation;
use App\Models\Person;
use App\Models\PersonMerge;
use App\Support\Import\Spreadsheet;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

/** All names are invented. */
class AlumniTest extends TestCase
{
    private function graduate(Person $person, string $date = '2026-06-01'): void
    {
        $student = $person->studentRecords()->first();
        $this->put("/people/$person->id/students/$student->id/status", ['status' => 'graduated', 'date' => $date])->assertSessionHasNoErrors();
    }

    private function oldGraduate(array $change = []): array
    {
        return ['record' => 'graduation', 'department_id' => $this->department('darul-ifta')->id, 'branch_id' => null, 'graduation_year' => 1995, ...$change];
    }

    public function test_graduating_links_to_the_student_record_without_a_second_profile(): void
    {
        $person = $this->addPerson($this->admin());
        $this->graduate($person);

        $graduation = Graduation::sole();
        $this->assertSame([$person->id, $person->studentRecords()->value('id'), 2026], [$graduation->person_id, $graduation->student_record_id, $graduation->graduation_year]);
        $this->assertSame(1, Person::count());
        $this->get('/alumni')->assertInertia(fn ($p) => $p->where('people.total', 1)->where('people.data.0.id', $person->id));
        $this->get('/people')->assertInertia(fn ($p) => $p->count('people.data.0.records', 1));

        // Correcting the date corrects the year; a mistaken graduation disappears again.
        $this->graduate($person, '2026-01-15');
        $this->put("/people/$person->id/graduations/$graduation->id", ['certificate_no' => 'S-1', 'hijri_year' => 1447, 'graduation_year' => 1990])->assertSessionHasNoErrors();
        $this->assertSame([2026, 1447, 'S-1'], array_values($graduation->refresh()->only('graduation_year', 'hijri_year', 'certificate_no')));
        $this->delete("/people/$person->id/graduations/$graduation->id")->assertStatus(409);
        $student = $person->studentRecords()->first();
        $this->put("/people/$person->id/students/$student->id/status", ['status' => 'active'])->assertSessionHasNoErrors();
        $this->assertDatabaseCount('graduations', 0);
        $this->assertSame('S-1', AuditLog::firstWhere('action', 'graduation.removed')->old_values['certificate_no']);
        $this->get('/alumni')->assertInertia(fn ($p) => $p->where('people.total', 0));
    }

    public function test_an_old_graduate_needs_no_student_record(): void
    {
        $person = $this->addPerson($this->admin(), $this->oldGraduate(['graduation_year' => null, 'hijri_year' => 1415]));
        $this->assertSame(0, $person->studentRecords()->count());
        $this->get('/people?category=graduate')->assertInertia(fn ($p) => $p->where('people.data.0.records.0', fn ($r) => $r['kind'] === 'graduate' && $r['title'] === '1415 AH'));
        foreach (['/people?status=graduated', '/alumni?graduation_year=1415', '/people?department='.$this->department('darul-ifta')->id] as $url) {
            $this->get($url)->assertInertia(fn ($p) => $p->where('people.total', 1));
        }
        $this->get('/people?status=active')->assertInertia(fn ($p) => $p->where('people.total', 0));
        $this->get('/alumni?graduation_year=1416')->assertInertia(fn ($p) => $p->where('people.total', 0));

        $id = Graduation::sole()->id;
        $this->delete("/people/$person->id/graduations/$id")->assertSessionHasErrors('graduation');
        $this->post("/people/$person->id/graduations", $this->oldGraduate(['graduation_year' => null, 'hijri_year' => 1415]))->assertSessionHasErrors('graduation_year');
        $this->post("/people/$person->id/graduations", $this->oldGraduate(['graduation_year' => null]))->assertSessionHasErrors('graduation_year');
        $this->post("/people/$person->id/graduations", $this->oldGraduate(['hijri_year' => 1430]))->assertSessionHasErrors('hijri_year');
        $this->post("/people/$person->id/graduations", $this->oldGraduate(['hijri_year' => 1416]))->assertSessionHasNoErrors();
        $this->delete("/people/$person->id/graduations/$id")->assertSessionHasNoErrors();
        $this->assertDatabaseCount('graduations', 1);
    }

    public function test_a_graduation_typed_in_first_is_joined_to_the_student_record(): void
    {
        $person = $this->addPerson($this->admin());
        $this->post("/people/$person->id/graduations", $this->oldGraduate(['graduation_year' => 2026, 'certificate_no' => 'S-9']))->assertSessionHasNoErrors();
        $this->graduate($person);
        $this->assertNotNull(Graduation::sole()->student_record_id);
        $this->assertSame('S-9', Graduation::sole()->certificate_no);
    }

    public function test_profile_and_contact_history(): void
    {
        $admin = $this->admin();
        $person = $this->addPerson($admin);
        $this->put("/people/$person->id/alumni", ['occupation' => 'Teacher'])->assertNotFound();
        $this->graduate($person);
        $this->put("/people/$person->id/alumni", ['occupation' => 'Teacher', 'country' => 'XX'])->assertSessionHasErrors('country');
        $this->put("/people/$person->id/alumni", ['occupation' => 'Teacher', 'organisation' => 'Test school', 'country' => 'GB'])->assertSessionHasNoErrors();
        foreach (['occupation=school' => 1, 'occupation=100%25' => 0, 'country=GB' => 1, 'country=PK' => 0] as $query => $count) {
            $this->get("/alumni?$query")->assertInertia(fn ($p) => $p->where('people.total', $count));
        }
        $this->post("/people/$person->id/engagements", ['type' => 'call', 'occurred_on' => '2099-01-01', 'note' => 'x'])->assertSessionHasErrors('occurred_on');
        $this->post("/people/$person->id/engagements", ['type' => 'call', 'occurred_on' => '2026-07-01', 'note' => 'Invented call'])->assertSessionHasNoErrors();
        $this->get("/people/$person->id")->assertInertia(fn ($p) => $p->where('alumni.engagements.0.by', $admin->name)->where('alumni.profile.country', 'GB'));
        $id = DB::table('alumni_engagements')->value('id');
        $this->delete("/people/$person->id/engagements/$id")->assertRedirect();
        $this->assertSame('Invented call', AuditLog::firstWhere('action', 'engagement.removed')->old_values['note']);
    }

    public function test_departments_see_only_their_own_graduates(): void
    {
        $admin = $this->admin();
        $mine = $this->addPerson($admin, $this->oldGraduate());
        $theirs = $this->addPerson($admin, $this->oldGraduate(['full_name' => 'بلال', 'father_name' => 'یوسف', 'department_id' => $this->department('dars-e-nizami-qism-arabi')->id]));
        $both = $this->addPerson($admin, $this->oldGraduate(['full_name' => 'عمر', 'father_name' => 'خالد']));
        $this->post("/people/$both->id/graduations", $this->oldGraduate(['department_id' => $this->department('dars-e-nizami-qism-arabi')->id, 'graduation_year' => 1999]))->assertSessionHasNoErrors();
        $hidden = $both->graduations()->where('graduation_year', 1999)->value('id');

        $user = $this->departmentUser([['department_id' => $this->department('darul-ifta')->id]]);
        $this->actingAs($user);
        $this->get('/alumni')->assertInertia(fn ($p) => $p->where('people.total', 2)->count('people.data.1.graduations', 1)->count('people.data.0.graduations', 1));
        $this->get('/alumni?graduation_year=1999')->assertInertia(fn ($p) => $p->where('people.total', 0));
        $this->get('/people?graduation_year=1999')->assertInertia(fn ($p) => $p->where('people.total', 0));
        $this->get("/people/$theirs->id")->assertNotFound();
        $this->get("/people/$both->id")->assertInertia(fn ($p) => $p->count('graduations', 1));
        $this->put("/people/$both->id/graduations/$hidden", $this->oldGraduate())->assertNotFound();
        $this->post("/people/$theirs->id/engagements", ['type' => 'call', 'occurred_on' => '2026-07-01', 'note' => 'x'])->assertNotFound();
        $this->put("/people/$mine->id/alumni", ['occupation' => 'Writer'])->assertSessionHasNoErrors();
        $this->post("/people/$mine->id/graduations", $this->oldGraduate(['department_id' => $this->department('dars-e-nizami-qism-arabi')->id]))->assertSessionHasErrors('department_id');
    }

    public function test_export_includes_alumni_details(): void
    {
        $person = $this->addPerson($this->admin(), $this->oldGraduate());
        $this->put("/people/$person->id/alumni", ['occupation' => 'Teacher', 'country' => 'PK']);
        $query = http_build_query(['category' => 'graduate', 'columns' => ['full_name', 'category', 'graduation_year', 'occupation', 'country']]);
        $path = $this->get("/people/export?$query")->assertOk()->baseResponse->getFile()->getPathname();
        $this->assertSame(['احمد علی', 'Graduate', '1995', 'Teacher', 'Pakistan'], array_values(iterator_to_array(Spreadsheet::rows($path, 0))[2]));
    }

    public function test_merging_and_undoing_keeps_alumni_data_and_attendance(): void
    {
        $admin = $this->admin();
        $kept = $this->addPerson($admin, $this->oldGraduate());
        $other = $this->addPerson($admin, $this->oldGraduate(['graduation_year' => 2001, 'different_person' => true]));
        $this->put("/people/$kept->id/alumni", ['occupation' => 'Teacher']);
        $this->put("/people/$other->id/alumni", ['occupation' => 'Writer', 'country' => 'GB']);
        $event = Event::create(['title' => 'Test', 'starts_at' => now()->subDay()]);
        foreach ([$kept->id => 'unknown', $other->id => 'present'] as $id => $attendance) {
            $event->registrations()->create(['person_id' => $id, 'attendance' => $attendance]);
        }
        $pair = DB::table('duplicate_candidates')->value('id');
        $this->post("/duplicates/$pair/merge", ['keep' => $kept->id])->assertSessionHasNoErrors();

        $this->assertSame(2, $kept->graduations()->count());
        $this->assertSame(['Teacher', 'GB'], array_values($kept->alumniRecord()->first()->only('occupation', 'country')));
        $this->get("/events/$event->id")->assertInertia(fn ($p) => $p->where('counts.registered', 1)->where('counts.present', 1)->where('participants.total', 1));

        $this->post('/merges/'.PersonMerge::sole()->id.'/undo')->assertSessionHasNoErrors();
        $this->assertSame([1, 1], [$kept->graduations()->count(), $other->graduations()->count()]);
        $this->assertNull($kept->alumniRecord()->first()->country);
        $this->assertSame(['unknown', 'present'], DB::table('event_registrations')->orderBy('person_id')->pluck('attendance')->all());
    }
}
