<?php

namespace Tests\Feature;

use App\Jobs\ProcessImport;
use App\Models\AuditLog;
use App\Models\City;
use App\Models\CommunicationConsent;
use App\Models\ImportBatch;
use App\Models\Person;
use App\Models\User;
use App\Support\Import\Spreadsheet;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Illuminate\Testing\TestResponse;
use Tests\TestCase;

/** All names and numbers are invented. The queue runs immediately in tests. */
class ImportTest extends TestCase
{
    private const HEAD = ['نام', 'ولدیت', 'موبائل نمبر', 'رجسٹریشن نمبر'];

    protected function setUp(): void
    {
        parent::setUp();
        Storage::fake();
    }

    private function file(array $rows, string $name = 'list.xlsx'): UploadedFile
    {
        $path = tempnam(sys_get_temp_dir(), 'import');
        if (str_ends_with($name, '.csv')) {
            file_put_contents($path, implode("\n", array_map(fn ($r) => implode(',', $r), $rows)));
        } else {
            Spreadsheet::write($path, $rows);
        }

        return new UploadedFile($path, $name, null, null, true);
    }

    private function upload(User $user, array $rows, string $name = 'list.xlsx'): ImportBatch
    {
        $this->actingAs($user)->post('/imports', ['file' => $this->file($rows, $name)])->assertRedirect()->assertSessionHasNoErrors();

        return ImportBatch::latest('id')->first();
    }

    private function settings(array $change = [], array $defaults = []): array
    {
        return [
            'kind' => 'student', 'sheet' => 0, 'header_row' => 1, 'date_order' => 'dmy', 'add_cities' => false,
            'columns' => ['full_name', 'father_name', 'mobile', 'registration_no'],
            'defaults' => ['department_id' => $this->department('darul-ifta')->id, 'branch_id' => $this->markaz()->id, 'starts_on' => '2026-01-10', 'status' => 'active', ...$defaults],
            ...$change,
        ];
    }

    private function check(ImportBatch $batch, array $change = [], array $defaults = []): TestResponse
    {
        return $this->post("/imports/$batch->id/check", $this->settings($change, $defaults));
    }

    private function import(User $user, array $rows, array $change = [], array $defaults = []): ImportBatch
    {
        $batch = $this->upload($user, [$change['head'] ?? self::HEAD, ...$rows]);
        unset($change['head']);
        $this->check($batch, $change, $defaults)->assertRedirect()->assertSessionHasNoErrors();

        return $batch->refresh();
    }

    private function row(ImportBatch $batch, int $number)
    {
        return $batch->records()->firstWhere('row_number', $number);
    }

    private function approve(ImportBatch $batch): ImportBatch
    {
        $this->post("/imports/$batch->id/approve")->assertRedirect()->assertSessionHasNoErrors();

        return $batch->refresh();
    }

    public function test_headings_are_recognised_below_a_title_line(): void
    {
        $batch = $this->upload($this->admin(), [['فہرست طلبہ'], ['Sr', 'Student Name', "Father's Name", 'Mobile 1', 'Mobile 2', 'شعبہ'], ['1', 'احمد', 'محمود', '03001234567', '', '']]);
        $this->get("/imports/$batch->id")->assertInertia(fn ($page) => $page
            ->where('mapping.header_row', 2)->where('mapping.columns', [null, 'full_name', 'father_name', 'mobile', 'mobile', 'department']));
    }

    public function test_every_row_is_accounted_for_and_only_approved_rows_are_saved(): void
    {
        $batch = $this->import($this->admin(), [
            ['احمد علی', 'محمود', '0300 1234567', 'T-1'],
            ['بلال', 'یوسف', '0300 12', 'T-2'],
            ['', '', '', ''],
            ['', 'خالد', '03011234567', 'T-3'],
            ['حمزہ', 'طارق', '3.00123E+09', 'T-4'],
            ['سعد', 'عمر', '3021234567', 'T-5'],
        ]);

        $this->assertSame('review', $batch->status);
        $this->assertEquals(['ready' => 2, 'invalid' => 3], $batch->counts());
        $this->assertSame(1, $batch->options['empty_rows']);
        $this->assertStringContainsString('0300 12', $this->row($batch, 3)->errors['mobile']);
        $this->assertArrayHasKey('full_name', $this->row($batch, 5)->errors);
        $this->assertStringContainsString('damaged', $this->row($batch, 6)->errors['mobile']);
        $this->assertSame(0, Person::count());

        $this->approve($batch);
        $this->assertSame('done', $batch->status);
        $this->assertEquals(['imported' => 2, 'invalid' => 3], $batch->counts());
        $person = Person::firstWhere('full_name', 'سعد');
        $this->assertSame('+923021234567', $person->contacts()->sole()->value_normalized);
        $this->assertSame('T-5', $person->studentRecords()->sole()->registration_no);
        $this->assertSame('2026-01-10', $person->studentRecords()->sole()->enrollments()->sole()->starts_on->toDateString());
        $this->assertTrue(AuditLog::where('action', 'import.finished')->exists());
        $this->assertSame(['unknown'], CommunicationConsent::distinct()->pluck('status')->all());

        // A corrected row can still be imported, and nothing is saved twice.
        $row = $this->row($batch, 3);
        $this->put("/imports/$batch->id/rows/$row->id", ['mapped' => [...$row->mapped, 'mobile' => '03031234567']])->assertSessionHasNoErrors();
        $this->approve($batch);
        $this->assertSame(3, Person::count());
        $this->assertSame('0300 12', $row->refresh()->raw[2]);
        $this->put("/imports/$batch->id/rows/$row->id", ['mapped' => ['full_name' => 'x']])->assertStatus(409);
    }

    public function test_csv_and_bad_files(): void
    {
        $admin = $this->admin();
        $batch = $this->upload($admin, [self::HEAD, ['احمد', 'محمود', '03001234567', '7']], 'list.csv');
        $this->check($batch)->assertSessionHasNoErrors();
        $this->assertEquals(['ready' => 1], $batch->counts());

        foreach (['broken.xlsx' => 'not a workbook', 'old.csv' => "name\n\xC7\xE1\xE1", 'virus.php' => '<?php', 'old.xls' => 'x'] as $name => $content) {
            $this->post('/imports', ['file' => UploadedFile::fake()->createWithContent($name, $content)])->assertSessionHasErrors('file');
        }
        $this->assertSame(1, ImportBatch::count());
        $this->assertCount(1, Storage::allFiles('imports'));
    }

    public function test_mapping_is_checked(): void
    {
        $batch = $this->upload($this->admin(), [self::HEAD, ['احمد', 'محمود', '', '']]);
        $this->check($batch, ['columns' => [null, 'father_name', null, null]])->assertSessionHasErrors('columns');
        $this->check($batch, ['columns' => ['full_name', 'full_name', null, null]])->assertSessionHasErrors('columns');
        $this->check($batch, ['columns' => ['full_name', 'designation', null, null]])->assertSessionHasErrors('columns.1');
        $this->check($batch, [], ['department_id' => null])->assertSessionHasErrors('defaults.department_id');
        $this->check($batch, ['sheet' => 3])->assertSessionHasErrors('sheet');
        $this->assertSame('mapping', $batch->refresh()->status);
    }

    public function test_dates_cities_and_places_are_never_guessed(): void
    {
        City::create(['name_en' => 'Karachi', 'name_ur' => 'کراچی']);
        $head = ['Name', 'DOB', 'City', 'Dept', 'Gender'];
        $columns = ['full_name', 'date_of_birth', 'city', 'department', 'gender'];
        $rows = [
            ['احمد', '03/04/2010', 'كراچي', 'دارالافتاء', 'طالب علم'],
            ['بلال', '03/04/2010', 'karachi', 'دار الافتاء', 'مرد'],
            ['حمزہ', '31/02/2010', 'Karachi', 'Nowhere', 'male'],
            ['زید', '5/6/10', 'Lahore', '', ''],
            ['عمر', '40304', '', '', ''],
        ];
        $batch = $this->import($this->admin(), $rows, ['head' => $head, 'columns' => $columns]);
        $this->assertSame(['gender'], array_keys($this->row($batch, 2)->errors));
        $this->assertSame('ready', $this->row($batch, 3)->status);
        $this->assertEqualsCanonicalizing(['date_of_birth', 'department_id'], array_keys($this->row($batch, 4)->errors));
        $this->assertEqualsCanonicalizing(['date_of_birth', 'city'], array_keys($this->row($batch, 5)->errors));

        // The columns can be changed until something was imported.
        $this->check($batch, ['columns' => $columns, 'date_order' => 'mdy', 'add_cities' => true])->assertSessionHasNoErrors();
        $this->approve($batch);
        $this->assertSame('2010-03-04', Person::firstWhere('full_name', 'بلال')->date_of_birth->toDateString());
        $this->assertSame('2010-05-06', Person::firstWhere('full_name', 'عمر')->date_of_birth->toDateString());
        $this->check($batch, ['columns' => $columns])->assertStatus(409);
    }

    public function test_new_cities_are_added_once(): void
    {
        $this->approve($this->import($this->admin(), [['احمد', 'لاہور'], ['بلال', 'لاهور']], ['head' => ['Name', 'City'], 'columns' => ['full_name', 'city'], 'add_cities' => true]));
        $this->assertSame(1, City::where('name_ur', 'لاہور')->count());
        $this->assertSame(1, Person::distinct()->whereNotNull('city_id')->count('city_id'));
    }

    public function test_duplicates_wait_for_a_decision(): void
    {
        $admin = $this->admin();
        $known = $this->addPerson($admin, ['full_name' => 'عبد الرحمن', 'father_name' => 'یوسف', 'registration_no' => 'T-1', 'contacts' => [['type' => 'mobile', 'value' => '03001234567', 'belongs_to' => 'self']]]);
        $batch = $this->import($admin, [
            ['عبدالرحمن', 'يوسف', '03111234567', ''],
            ['مریم', 'یوسف', '03001234567', 'T-9'],
            ['سعد', 'عمر', '', 'T-1'],
            ['انس', 'زید', '', ''],
            ['انس', 'زید', '', ''],
        ]);

        $this->assertSame('duplicate', $this->row($batch, 2)->status);
        // A sister on the same number is information, not a duplicate.
        $this->assertSame('ready', $this->row($batch, 3)->status);
        $this->assertSame('family', $this->row($batch, 3)->matches[0]['reason']);
        $this->assertSame('registration', $this->row($batch, 4)->matches[0]['reason']);
        $this->assertSame('ready', $this->row($batch, 5)->status);
        $this->assertSame([['row' => 5, 'reason' => 'name_father']], $this->row($batch, 6)->matches);

        $this->approve($batch);
        $this->assertEquals(['imported' => 2, 'duplicate' => 3], $batch->counts());
        $this->assertSame(3, Person::count());

        $decide = fn (int $row, array $data) => $this->put("/imports/$batch->id/rows/{$this->row($batch, $row)->id}/decision", $data);
        $decide(2, ['resolution' => 'update', 'person_id' => Person::latest('id')->value('id')])->assertSessionHasErrors('person_id');
        $decide(2, ['resolution' => 'update', 'person_id' => $known->id])->assertSessionHasNoErrors();
        $decide(4, ['resolution' => 'skip'])->assertSessionHasNoErrors();
        $decide(6, ['resolution' => 'create'])->assertSessionHasNoErrors();
        $this->approve($batch);
        $this->assertEquals(['imported' => 3, 'updated' => 1, 'skipped' => 1], $batch->counts());
        $this->assertSame(4, Person::count());

        $known->refresh();
        $this->assertSame('عبد الرحمن', $known->full_name);
        $this->assertEqualsCanonicalizing(['+923001234567', '+923111234567'], $known->contacts()->pluck('value_normalized')->all());
        $this->assertSame(1, $known->studentRecords()->count());
        $this->assertDatabaseHas('duplicate_candidates', ['status' => 'dismissed']);
    }

    public function test_updating_keeps_existing_details_and_reports_the_difference(): void
    {
        $admin = $this->admin();
        $known = $this->addPerson($admin, ['full_name' => 'احمد', 'father_name' => 'محمود', 'address' => 'old address']);
        $batch = $this->import($admin, [['احمد', 'محمود', 'new address', 'north']], ['head' => ['a', 'b', 'c', 'd'], 'columns' => ['full_name', 'father_name', 'address', 'area']]);
        $this->put("/imports/$batch->id/rows/{$this->row($batch, 2)->id}/decision", ['resolution' => 'update', 'person_id' => $known->id]);
        $this->approve($batch);
        $known->refresh();
        $this->assertSame(['old address', 'north'], [$known->address, $known->area]);
        $this->assertStringContainsString('new address', implode(' ', $this->row($batch, 2)->notes));
    }

    public function test_graduates_teachers_and_connections(): void
    {
        $admin = $this->admin();
        $this->approve($this->import($admin, [['احمد', '30/06/2020'], ['بلال', ''], ['زید', '01/01/2010']],
            ['head' => ['a', 'b'], 'columns' => ['full_name', 'ended_on']], ['status' => 'graduated', 'starts_on' => '2012-01-01']));
        $student = Person::sole()->studentRecords()->sole();
        $this->assertSame(['graduated', '2020-06-30'], [$student->status, $student->enrollments()->sole()->ends_on->toDateString()]);

        $this->approve($this->import($admin, [['استاد نمونہ', 'مدرس']], ['kind' => 'teacher', 'head' => ['a', 'b'], 'columns' => ['full_name', 'designation']], ['status' => null]));
        $this->assertDatabaseHas('employment_records', ['kind' => 'teacher', 'designation' => 'مدرس']);
        $this->approve($this->import($admin, [['معاون نمونہ']], ['kind' => 'associated', 'head' => ['a'], 'columns' => ['full_name']], ['association_type' => 'Donor', 'status' => null]));
        $this->assertDatabaseHas('person_associations', ['association_type' => 'Donor']);
    }

    public function test_a_department_uploads_only_into_its_own_scope_and_cannot_approve(): void
    {
        $admin = $this->admin();
        $hidden = $this->addPerson($admin, ['full_name' => 'خالد', 'father_name' => 'انس', 'department_id' => $this->department('dars-e-nizami-qism-arabi')->id]);
        $user = $this->departmentUser([['department_id' => $this->department('darul-ifta')->id]]);
        $user->givePermissionTo('imports.create');

        $batch = $this->import($user, [['احمد', 'محمود', '', ''], ['خالد', 'انس', '', '']]);
        $this->assertSame('ready', $this->row($batch, 2)->status);
        // Told that a similar person exists elsewhere, but not who.
        $this->get("/imports/$batch->id")->assertInertia(fn ($p) => $p->where('rows.data.1.hidden', 1)->where('rows.data.1.people', []));
        $id = $this->row($batch, 3)->id;
        $this->put("/imports/$batch->id/rows/$id/decision", ['resolution' => 'create'])->assertSessionHasErrors('resolution');
        $this->put("/imports/$batch->id/rows/$id/decision", ['resolution' => 'update', 'person_id' => $hidden->id])->assertSessionHasErrors('person_id');
        $this->post("/imports/$batch->id/approve")->assertForbidden();
        $this->post("/imports/$batch->id/submit")->assertRedirect();
        $this->assertSame('submitted', $batch->refresh()->status);
        $this->put("/imports/$batch->id/rows/$id/decision", ['resolution' => 'skip'])->assertStatus(409);

        $other = $this->departmentUser([['department_id' => $this->department('darul-ifta')->id]]);
        $other->givePermissionTo('imports.create');
        $this->actingAs($other)->get("/imports/$batch->id")->assertNotFound();
        $this->get("/imports/$batch->id/report")->assertNotFound();

        $this->actingAs($admin);
        $this->approve($batch);
        $this->assertEquals(['imported' => 1, 'duplicate' => 1], $batch->counts());

        // Even with the administrator's approval, a file cannot place people outside its uploader's departments.
        $foreign = $this->import($user, [['زید', 'عمر', '', '']], [], ['department_id' => $this->department('dars-e-nizami-qism-arabi')->id]);
        $this->assertSame('invalid', $this->row($foreign, 2)->status);
    }

    public function test_report_lists_every_unsaved_row_and_runs_no_formulas(): void
    {
        $batch = $this->import($this->admin(), [['=1+1', '', 'abc', ''], ['احمد', 'محمود', '', '']]);
        $this->approve($batch);
        $response = $this->get("/imports/$batch->id/report")->assertOk();
        $path = tempnam(sys_get_temp_dir(), 'r').'.xlsx';
        copy($response->baseResponse->getFile()->getPathname(), $path);
        $rows = iterator_to_array(Spreadsheet::rows($path, 0));
        $this->assertCount(2, $rows);
        $this->assertSame(self::HEAD, array_slice($rows[1], 3));
        $this->assertSame(['2', 'Needs correction'], array_slice($rows[2], 0, 2));
        $this->assertStringNotContainsString('<f>', (string) file_get_contents("zip://$path#xl/worksheets/sheet1.xml"));
    }

    public function test_discarding_removes_the_file_but_not_the_history(): void
    {
        $batch = $this->import($this->admin(), [['احمد', 'محمود', '', '']]);
        $this->delete("/imports/$batch->id")->assertRedirect('/imports');
        $this->assertSame('discarded', $batch->refresh()->status);
        $this->assertSame([0, []], [$batch->records()->count(), Storage::allFiles('imports')]);
        $this->get("/imports/$batch->id")->assertOk();

        $kept = $this->import($this->admin(), [['احمد', 'محمود', '', '']]);
        $this->approve($kept);
        $this->delete("/imports/$kept->id")->assertStatus(409);
    }

    public function test_an_import_that_stopped_halfway_continues_without_saving_twice(): void
    {
        $batch = $this->import($this->admin(), [['احمد', 'محمود', '', 'T-1'], ['بلال', 'یوسف', '', 'T-2']]);
        $later = $this->row($batch, 3);
        $later->update(['status' => 'skipped']);
        $this->approve($batch);
        // As if the server stopped after the first row.
        $later->update(['status' => 'ready']);
        $batch->update(['status' => 'importing']);
        (new ProcessImport($batch->id))->failed(null);
        $this->assertSame('failed', $batch->refresh()->status);

        $this->approve($batch);
        $this->assertSame(['done', 2], [$batch->status, Person::count()]);
        (new ProcessImport($batch->id))->handle();
        $this->assertSame(2, Person::count());
    }

    public function test_old_graduates_are_imported_with_hijri_or_gregorian_years(): void
    {
        $admin = $this->admin();
        $rows = [['احمد', 'محمود', '۱۴۴۵ھ', 'Pakistan', 'Teacher'], ['بلال', 'یوسف', '2019', 'سعودی عرب', ''], ['عمر', 'خالد', 'پرانا', 'Nowhere', '']];
        $batch = $this->upload($admin, [['نام', 'ولدیت', 'سال فراغت', 'ملک', 'پیشہ'], ...$rows]);
        $change = ['kind' => 'graduate', 'columns' => ['full_name', 'father_name', 'graduation_year', 'country', 'occupation']];
        $place = ['department_id' => $this->department('darul-ifta')->id];
        $this->post("/imports/$batch->id/check", ['defaults' => $place, ...$change] + $this->settings())->assertSessionHasNoErrors();
        $this->assertEqualsCanonicalizing(['graduation_year', 'country'], array_values(array_intersect(array_keys($this->row($batch, 4)->errors), ['graduation_year', 'country'])));
        $this->approve($batch);

        $this->assertSame(2, Person::count());
        $this->assertDatabaseHas('graduations', ['hijri_year' => 1445, 'graduation_year' => null, 'department_id' => $place['department_id'], 'student_record_id' => null]);
        $this->assertDatabaseHas('graduations', ['graduation_year' => 2019, 'hijri_year' => null]);
        $this->assertDatabaseHas('alumni_records', ['country' => 'PK', 'occupation' => 'Teacher']);
        $this->assertDatabaseHas('alumni_records', ['country' => 'SA']);

        // The same list again completes the person instead of adding a second graduation.
        $again = $this->upload($admin, [['x'], ['احمد', 'محمود', '1445', 'India', 'Writer']]);
        $this->post("/imports/$again->id/check", ['defaults' => $place, ...$change] + $this->settings())->assertSessionHasNoErrors();
        $row = $this->row($again, 2);
        $this->put("/imports/$again->id/rows/$row->id/decision", ['resolution' => 'update', 'person_id' => $row->matches[0]['person_id']])->assertSessionHasNoErrors();
        $this->approve($again);
        $this->assertDatabaseCount('graduations', 2);
        $this->assertDatabaseHas('alumni_records', ['country' => 'PK', 'occupation' => 'Teacher']);
    }

    public function test_consent_column_counts_only_when_it_says_yes_or_no(): void
    {
        $admin = $this->admin();
        $set = ['head' => [...self::HEAD, 'Consent'], 'columns' => ['full_name', 'father_name', 'mobile', 'registration_no', 'consent']];
        $batch = $this->approve($this->import($admin, [['الف', 'والد', '03005550101', '1', 'yes'], ['ب', 'والد', '03005550102', '2', 'No'], ['ج', 'والد', '03005550103', '3', ''], ['د', 'والد', '03005550104', '4', 'maybe']], $set));
        $this->assertSame('invalid', $this->row($batch, 5)->status);
        $status = fn () => CommunicationConsent::where('purpose', 'promotional')->orderBy('id')->pluck('status', 'value_normalized')->all();
        $this->assertSame(['+923005550101' => 'granted', '+923005550102' => 'withdrawn', '+923005550103' => 'unknown'], $status());
        $this->assertNull(CommunicationConsent::where('status', 'granted')->first()->consented_at);

        // The same people again, now with "yes" for everyone: the one who said no stays a no.
        $again = $this->import($admin, [['الف', 'والد', '03005550101', '1', 'yes'], ['ب', 'والد', '03005550102', '2', 'yes']], $set);
        foreach ([2 => 0, 3 => 1] as $row => $i) {
            $this->put("/imports/$again->id/rows/{$this->row($again, $row)->id}/decision", ['resolution' => 'update', 'person_id' => Person::orderBy('id')->get()[$i]->id])->assertSessionHasNoErrors();
        }
        $this->approve($again);
        $this->assertSame('withdrawn', $status()['+923005550102']);
        $this->assertStringContainsString('+923005550102', json_encode($this->row($again, 3)->notes));
        $this->assertSame(2, CommunicationConsent::where('status', 'granted')->count());
    }
}
