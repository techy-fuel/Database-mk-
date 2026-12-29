<?php

namespace Tests\Feature;

use App\Models\AuditLog;
use App\Models\City;
use App\Models\CustomField;
use App\Models\EmploymentPrivate;
use App\Models\Person;
use App\Models\SavedFilter;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Inertia\Testing\AssertableInertia as Page;
use Tests\TestCase;

class PeopleTest extends TestCase
{
    /** @return list<int> */
    private function found(array $filters): array
    {
        $ids = [];
        $this->get('/people?'.http_build_query($filters))->assertOk()
            ->assertInertia(function (Page $p) use (&$ids) {
                $ids = collect($p->toArray()['props']['people']['data'])->pluck('id')->sort()->values()->all();
            });

        return $ids;
    }

    public function test_create_saves_everything_and_audits(): void
    {
        $city = City::create(['name_en' => 'Test City']);
        $field = CustomField::create(['name_en' => 'Blood group', 'data_type' => 'text']);
        $person = $this->addPerson($this->admin(), [
            'city_id' => $city->id, 'gender' => 'male', 'date_of_birth' => '2010-02-03', 'registration_no' => 'T-1', 'admitted_on' => '2025-04-01',
            'contacts' => [['type' => 'mobile', 'value' => '0300 1234567', 'belongs_to' => 'guardian'], ['type' => 'email', 'value' => 'Someone@Example.com', 'belongs_to' => 'self']],
            'guardians' => [['guardian_name' => 'محمود', 'relation' => 'والد']],
            'custom' => [$field->id => 'B+'],
        ]);

        $this->assertSame(['+923001234567', 'someone@example.com'], $person->contacts->pluck('value_normalized')->all());
        $this->assertSame('0300 1234567', $person->contacts[0]->value_raw);
        $this->assertSame(2025, $person->studentRecords->first()->admission_year);
        $this->assertSame(1, $person->studentRecords->first()->enrollments()->whereNull('ends_on')->count());
        $this->assertSame(['person.created', 'student.created'], AuditLog::orderBy('id')->pluck('action')->all());

        $this->get("/people/{$person->id}")->assertInertia(fn (Page $p) => $p->component('People/Show')
            ->where('person.guardians.0.guardian_name', 'محمود')->where("person.custom.{$field->id}", 'B+')
            ->has('students.0.enrollments', 1)->where('manageable', true)->missing('person.name_search'));
    }

    public function test_validation_saves_nothing(): void
    {
        $this->addPerson($this->admin(), ['registration_no' => 'T-1']);
        $field = CustomField::create(['name_en' => 'Needed', 'data_type' => 'number', 'is_required' => true]);
        $bad = $this->personForm([
            'full_name' => '--', 'date_of_birth' => '2999-01-01', 'contacts' => [['type' => 'mobile', 'value' => '12', 'belongs_to' => 'self']],
        ]);
        $this->post('/people', $bad)->assertSessionHasErrors(['full_name', 'date_of_birth', "custom.{$field->id}" => 'The Needed field is required.']);
        $custom = ['custom' => [$field->id => '5']];
        $this->post('/people', $this->personForm([...$custom, 'contacts' => $bad['contacts']]))->assertSessionHasErrors('contacts.0.value');
        $this->post('/people', $this->personForm([...$custom, 'registration_no' => 'T-1']))->assertSessionHasErrors('registration_no');
        $this->post('/people', $this->personForm([...$custom, 'record' => null]))->assertSessionHasErrors('record');
        $this->post('/people', $this->personForm([...$custom, 'branch_id' => DB::table('branches')->where('code', 'madrasatur-rasheed')->value('id')]))
            ->assertSessionHasErrors('branch_id');
        $this->assertSame(1, Person::count());
    }

    public function test_update_keeps_contact_identity_and_records_old_and_new(): void
    {
        $phone = ['type' => 'mobile', 'value' => '03001234567', 'belongs_to' => 'self'];
        $person = $this->addPerson($this->admin(), ['contacts' => [$phone]]);
        $contact = $person->contacts->first()->id;

        $this->put("/people/{$person->id}", $this->personForm(['full_name' => 'احمد رضا', 'contacts' => [
            ['type' => 'landline', 'value' => '021 34567890', 'belongs_to' => 'self'], [...$phone, 'value' => '+92 300 1234567'],
        ]]))->assertRedirect("/people/{$person->id}")->assertSessionHasNoErrors();

        $this->assertSame($contact, $person->contacts()->firstWhere('type', 'mobile')->id);
        $this->assertFalse($person->contacts()->find($contact)->is_primary);
        $log = AuditLog::firstWhere('action', 'person.updated');
        $this->assertSame(['احمد علی', 'احمد رضا'], [$log->old_values['full_name'], $log->new_values['full_name']]);

        $this->put("/people/{$person->id}", $this->personForm(['full_name' => 'احمد رضا', 'contacts' => [
            ['type' => 'landline', 'value' => '021 34567890', 'belongs_to' => 'self'], [...$phone, 'value' => '+92 300 1234567'],
        ]]));
        $this->assertSame(1, AuditLog::where('action', 'person.updated')->count(), 'saving without a change is not logged');
    }

    public function test_search_finds_every_spelling_and_identifier(): void
    {
        $admin = $this->admin();
        $a = $this->addPerson($admin, ['full_name' => 'عبد الرحمٰن کریمی', 'full_name_latin' => 'Abdur Rahman', 'father_name' => 'یوسف', 'registration_no' => 'HF-77',
            'contacts' => [['type' => 'mobile', 'value' => '0300 1234567', 'belongs_to' => 'self'], ['type' => 'email', 'value' => 'ar@example.com', 'belongs_to' => 'self']]])->id;
        $this->addPerson($admin, ['full_name' => 'بلال']);

        foreach (['عبدالرحمن', 'عبد الرحمن', "\u{0643}\u{0631}\u{064A}\u{0645}\u{064A}", 'rahman ABDUR', 'یوسف کریمی', 'hf-77', '+923001234567', '03001234567', '0300 123', '1234567', 'AR@example.com'] as $term) {
            $this->assertSame([$a], $this->found(['search' => $term]), $term);
        }
        foreach (['زید', '%', '---', 'کریمی بلال', '99999'] as $term) {
            $this->assertSame([], $this->found(['search' => $term]), $term);
        }
    }

    public function test_filters_sort_and_pages(): void
    {
        $admin = $this->admin();
        $hifz = $this->department('quran-karim-hifz-o-nazra')->id;
        $student = $this->addPerson($admin, ['full_name' => 'Aa', 'gender' => 'male', 'admission_year' => 2024])->id;
        $girl = $this->addPerson($admin, ['full_name' => 'Bb', 'gender' => 'female', 'department_id' => $hifz])->id;
        $teacher = $this->addPerson($admin, ['full_name' => 'Cc', 'record' => 'employment', 'kind' => 'teacher', 'designation' => 'Teacher', 'department_id' => $hifz])->id;
        $former = $this->addPerson($admin, ['full_name' => 'Dd', 'record' => 'employment', 'kind' => 'staff', 'designation' => 'Clerk', 'joined_on' => '2020-01-01', 'ended_on' => '2022-01-01'])->id;
        $donor = $this->addPerson($admin, ['full_name' => 'Ee', 'record' => 'association', 'association_type' => 'Donor'])->id;

        foreach ([
            [['category' => 'student'], [$student, $girl]], [['category' => 'teacher'], [$teacher]], [['category' => 'staff'], [$former]],
            [['category' => 'staff', 'status' => 'active'], []], [['category' => 'associated'], [$donor]], [['gender' => 'female'], [$girl]],
            [['department' => $hifz], [$girl, $teacher]], [['department' => $hifz, 'category' => 'student'], [$girl]],
            [['admission_year' => 2024], [$student]], [['status' => 'graduated'], []], [['branch' => $this->markaz()->id], [$student, $girl, $teacher, $former, $donor]],
        ] as [$filters, $expected]) {
            $this->assertSame($expected, $this->found($filters), json_encode($filters));
        }

        $this->get('/people?sort=full_name&direction=desc')->assertInertia(fn (Page $p) => $p->where('people.data.0.id', $donor));
        $this->get('/people?sort=password')->assertSessionHasErrors('sort');
        $this->get('/dashboard')->assertInertia(fn (Page $p) => $p->where('counts.students', 2)->where('counts.teachers', 1)->where('counts.staff', 0));
        for ($i = 0; $i < 22; $i++) {
            Person::create(['full_name' => "Page $i"]);
        }
        $this->get('/people?page=2')->assertInertia(fn (Page $p) => $p->has('people.data', 2)->where('people.total', 27));
    }

    public function test_confidential_employment_data_is_separate_and_encrypted(): void
    {
        $secret = 'invented confidential text';
        $person = $this->addPerson($this->admin(), ['record' => 'employment', 'kind' => 'teacher', 'designation' => 'Teacher', 'confidential_notes' => $secret]);
        $this->get("/people/{$person->id}")->assertSee($secret);
        $this->assertStringNotContainsString('invented', DB::table('employment_private')->value('confidential_notes'));
        $this->assertStringNotContainsString('invented', AuditLog::all()->toJson());

        $user = $this->departmentUser([['department_id' => $this->department('darul-ifta')->id]]);
        $this->actingAs($user)->get("/people/{$person->id}")->assertOk()->assertDontSee($secret);
        $record = $person->employmentRecords->first();
        $this->put("/people/{$person->id}/employment/{$record->id}", ['kind' => 'teacher', 'designation' => 'Senior', 'department_id' => $record->department_id,
            'branch_id' => $record->branch_id, 'confidential_notes' => 'overwrite'])->assertRedirect()->assertSessionHasNoErrors();
        $this->assertSame('Senior', $record->fresh()->designation);
        $this->assertSame($secret, EmploymentPrivate::first()->confidential_notes);
    }

    public function test_photo_is_private_and_stripped(): void
    {
        Storage::fake();
        $person = $this->addPerson($this->admin());
        $jpeg = UploadedFile::fake()->image('p.jpg', 1200, 800);
        $bytes = file_get_contents($jpeg->getPathname());
        file_put_contents($jpeg->getPathname(), substr($bytes, 0, 2)."\xFF\xFE".pack('n', 14).'SECRET-PLACE'.substr($bytes, 2));

        $this->post("/people/{$person->id}/photo", ['photo' => $jpeg])->assertRedirect()->assertSessionHasNoErrors();
        [$path] = Storage::allFiles();
        $this->assertStringNotContainsString('SECRET-PLACE', Storage::get($path));
        $this->assertSame([600, 400], array_slice(getimagesizefromstring(Storage::get($path)), 0, 2));
        $this->get("/people/{$person->id}/photo")->assertOk()->assertHeader('Content-Type', 'image/jpeg');
        $this->post("/people/{$person->id}/photo", ['photo' => UploadedFile::fake()->create('x.svg', 5, 'image/svg+xml')])->assertSessionHasErrors('photo');

        $this->actingAs($this->departmentUser([['department_id' => $this->department('al-khalil-welfare')->id]]))->get("/people/{$person->id}/photo")->assertNotFound();
        $this->actingAs($this->admin())->delete("/people/{$person->id}/photo")->assertRedirect();
        $this->assertSame([], Storage::allFiles());
    }

    public function test_archive_hides_and_restore_returns(): void
    {
        $person = $this->addPerson($this->admin());
        $this->delete("/people/{$person->id}")->assertRedirect('/people');
        $this->assertSame([], $this->found([]));
        $this->assertSame([$person->id], $this->found(['archived' => 1]));
        $this->get("/people/{$person->id}")->assertInertia(fn (Page $p) => $p->where('manageable', false)->where('person.archived', true));
        $this->put("/people/{$person->id}", $this->personForm())->assertNotFound();

        $user = $this->departmentUser([['department_id' => $this->department('darul-ifta')->id]]);
        $this->actingAs($user)->get("/people/{$person->id}")->assertNotFound();
        $this->assertSame([], $this->found(['archived' => 1]));

        $this->actingAs($this->admin())->put("/people/{$person->id}/restore")->assertRedirect();
        $this->assertSame([$person->id], $this->found([]));
    }

    public function test_saved_filters_are_personal(): void
    {
        $this->actingAs($this->admin())->post('/saved-filters', ['name' => 'Girls', 'gender' => 'female', 'junk' => 'x'])->assertRedirect()->assertSessionHasNoErrors();
        $this->assertSame(['gender' => 'female'], SavedFilter::first()->filters);
        $this->get('/people')->assertInertia(fn (Page $p) => $p->has('saved', 1));

        $id = SavedFilter::value('id');
        $this->actingAs($this->admin())->get('/people')->assertInertia(fn (Page $p) => $p->has('saved', 0));
        $this->delete("/saved-filters/$id")->assertNotFound();
    }
}
