<?php

namespace Tests\Feature;

use App\Models\AudienceSegment;
use App\Models\Campaign;
use App\Models\City;
use App\Models\MessageTemplate;
use App\Models\Person;
use App\Models\User;
use App\Support\AccessScope;
use App\Support\Import\Spreadsheet;
use App\Support\PersonSearch;
use App\Support\Statistics;
use Illuminate\Testing\TestResponse;
use Tests\TestCase;

/** All names and numbers are invented. */
class ReportTest extends TestCase
{
    private User $boss;

    private int $n = 0;

    protected function setUp(): void
    {
        parent::setUp();
        $this->boss = $this->admin();
    }

    private function add(array $change = []): Person
    {
        return $this->addPerson($this->boss, ['full_name' => 'فرد '.++$this->n, 'father_name' => "والد $this->n", 'different_person' => true, ...$change]);
    }

    private function change(Person $person, string $status): void
    {
        $this->actingAs($this->boss)->put("/people/$person->id/students/{$person->studentRecords()->first()->id}/status", ['status' => $status, 'date' => '2026-06-01'])->assertSessionHasNoErrors();
    }

    /** Two departments, with at least one person of every kind, and one who is several things at once. */
    private function fixture(): array
    {
        $ifta = $this->department('darul-ifta')->id;
        $arabi = $this->department('dars-e-nizami-qism-arabi')->id;
        $city = City::create(['name_en' => 'Karachi', 'name_ur' => 'کراچی'])->id;
        $people = [
            'a' => $this->add(['admission_year' => 2026, 'gender' => 'male', 'city_id' => $city]),
            'b' => $this->add(['admission_year' => 2025, 'gender' => 'female']),
            'suspended' => $this->add(),
            'left' => $this->add(['city_id' => $city]),
            'graduated' => $this->add(),
            'other' => $this->add(['department_id' => $arabi, 'gender' => 'male']),
            'teacher' => $this->add(['record' => 'employment', 'kind' => 'teacher', 'designation' => 'Teacher']),
            'clerk' => $this->add(['record' => 'employment', 'kind' => 'staff', 'designation' => 'Clerk', 'department_id' => $arabi]),
            'old' => $this->add(['record' => 'graduation', 'graduation_year' => 1990, 'branch_id' => null]),
            'hijri' => $this->add(['record' => 'graduation', 'hijri_year' => 1405]),
            'archived' => $this->add(['admission_year' => 2026]),
        ];
        $this->change($people['suspended'], 'suspended');
        $this->change($people['left'], 'left');
        $this->change($people['graduated'], 'graduated');
        // An old graduate of one department who now studies in another.
        $this->post("/people/{$people['other']->id}/graduations", ['department_id' => $ifta, 'branch_id' => $this->markaz()->id, 'graduation_year' => 1990])->assertSessionHasNoErrors();
        $people['archived']->delete();

        return $people;
    }

    /** @return array<string, array<string, list<?int>>> table => label => numbers */
    private function figures(TestResponse $response): array
    {
        return collect($response->inertiaProps('tables'))->mapWithKeys(fn ($t) => [$t['key'] => collect($t['rows'])->mapWithKeys(fn ($r) => [$r['label'] => array_column($r['cells'], 'n')])->all()])->all();
    }

    public function test_every_figure_is_a_count_of_real_records(): void
    {
        $empty = $this->figures($this->actingAs($this->boss)->get('/reports/people')->assertOk());
        $this->assertSame([[0]], array_values(array_unique($empty['summary'], SORT_REGULAR)));
        $this->assertSame([], $empty['city'] + $empty['graduation'] + $empty['admission'] + $empty['gender'] + $empty['course']);

        $this->fixture();
        $f = $this->figures($this->get('/reports/people'));
        $this->assertSame(['Registered people' => [10], 'Current students' => [3], 'Suspended students' => [1], 'Former students' => [4], 'Alumni' => [4],
            'Current teachers' => [1], 'Current staff' => [1], 'Other connections' => [0]], $f['summary']);
        $names = fn (string $code) => $this->department($code)->name_en ?: $this->department($code)->name_ur;
        $this->assertCount(22, $f['department']);
        $this->assertSame([2, 4, 1, 0], $f['department'][$names('darul-ifta')]);
        $this->assertSame([1, 0, 0, 1], $f['department'][$names('dars-e-nizami-qism-arabi')]);
        $this->assertSame([0, 1, 0, 0], $f['branch']['Not recorded']);
        $this->assertSame([3, 3, 1, 1], $f['branch'][$this->markaz()->name_en ?: $this->markaz()->name_ur]);
        $this->assertSame(['Male' => [2], 'Female' => [1]], $f['gender']);
        $this->assertSame([[2], [8]], array_values($f['city']));
        $this->assertSame([2026 => [1], 2025 => [1], 'Not recorded' => [4]], $f['admission']);
        $this->assertSame([2026 => [1], 1990 => [2], '1405 AH (only the Hijri year is recorded)' => [1]], $f['graduation']);
    }

    public function test_every_number_opens_a_list_with_exactly_that_many_people(): void
    {
        $people = $this->fixture();
        $department = $this->department('darul-ifta')->id;
        $user = $this->departmentUser([['department_id' => $department]]);
        $checked = 0;
        foreach ([[$this->boss, ''], [$this->boss, "?department=$department"], [$this->boss, "?department=$department&branch={$this->markaz()->id}"], [$user, '']] as [$who, $query]) {
            $tables = $this->actingAs($who)->get("/reports/people$query")->inertiaProps('tables');
            foreach ($tables as $table) {
                foreach ($table['rows'] as $row) {
                    foreach ($row['cells'] as $cell) {
                        if ($cell['href']) {
                            parse_str((string) parse_url($cell['href'], PHP_URL_QUERY), $filters);
                            $this->assertSame($cell['n'], PersonSearch::query(AccessScope::for($who), $filters)->count(), "{$table['key']}: {$row['label']}: {$cell['href']}");
                            $checked++;
                        }
                    }
                }
            }
        }
        $this->assertGreaterThan(50, $checked);
        // Through the real page once, with the new category.
        $this->actingAs($this->boss)->get('/people?category=former')->assertInertia(fn ($p) => $p->where('people.total', 4));
        // Whoever studies again is a current student, not a former one.
        $former = PersonSearch::query(AccessScope::for($this->boss), ['category' => 'former'])->pluck('id')->all();
        $this->assertEqualsCanonicalizing(array_map(fn ($k) => $people[$k]->id, ['left', 'graduated', 'old', 'hijri']), $former);
    }

    public function test_departments_count_only_their_own(): void
    {
        $this->fixture();
        $user = $this->departmentUser([['department_id' => $this->department('darul-ifta')->id]]);
        $f = $this->figures($this->actingAs($user)->get('/reports/people')->assertOk());
        // The graduate who now studies elsewhere is visible here as a graduate only.
        $this->assertSame([9], $f['summary']['Registered people']);
        $this->assertSame([[2], [0]], [$f['summary']['Current students'], $f['summary']['Current staff']]);
        $this->assertCount(1, $f['department']);
        // Asking for somebody else's department shows nothing.
        $other = $this->department('dars-e-nizami-qism-arabi')->id;
        $f = $this->figures($this->get("/reports/people?department=$other"));
        $this->assertSame([[0]], array_values(array_unique($f['summary'], SORT_REGULAR)));
        $this->assertSame([], $f['department']);
        $nobody = $this->figures($this->actingAs($this->departmentUser())->get('/reports/people')->assertOk());
        $this->assertSame([0], $nobody['summary']['Registered people']);
    }

    public function test_excel_holds_the_same_figures_as_the_page(): void
    {
        $this->fixture();
        $department = $this->department('darul-ifta')->id;
        $tables = $this->actingAs($this->boss)->get("/reports/people?department=$department")->inertiaProps('tables');
        $file = $this->get("/reports/people/export?department=$department")->assertOk()->baseResponse->getFile()->getPathname();
        $rows = array_values(iterator_to_array(Spreadsheet::rows($file, 0)));
        $expected = [];
        foreach ($tables as $t) {
            $expected[] = [$t['title'], ...$t['columns']];
            foreach ($t['rows'] as $r) {
                $expected[] = [$r['label'], ...array_map(fn ($c) => (string) $c['n'], $r['cells'])];
            }
        }
        $this->assertSame($expected, array_values(array_filter(array_slice($rows, 1), fn ($r) => array_filter($r, filled(...)))));
        // Numbers are real numbers, so Excel can add them up.
        $this->assertStringContainsString('<v>', file_get_contents("zip://$file#xl/worksheets/sheet1.xml"));
        $this->assertDatabaseHas('audit_logs', ['action' => 'report.exported']);
        $this->assertDatabaseHas('export_logs', ['module' => 'people-report', 'user_id' => $this->boss->id]);
    }

    private function campaign(string $channel, ?string $driver, string $started, array $statuses): Campaign
    {
        $by = ['created_by' => $this->boss->id];
        $i = ++$this->n;
        $template = MessageTemplate::create(['channel' => $channel, 'name' => "t$i", 'language' => 'en', 'purpose' => 'promotional', 'body' => 'x', 'is_active' => true, ...$by]);
        $segment = AudienceSegment::firstOrCreate(['name' => 's'], ['filters' => [], 'is_active' => true, ...$by]);
        $campaign = Campaign::create(['name' => "C$i", 'segment_id' => $segment->id, 'template_id' => $template->id, 'driver' => $driver, 'status' => 'done', 'started_at' => $started, ...$by]);
        foreach ($statuses as $status) {
            $person = Person::create(['full_name' => 'خفیہ نام']);
            $campaign->recipients()->create(['person_id' => $person->id, 'status' => $status, 'address' => $status === 'skipped' ? null : "x$person->id@school.test"]);
        }

        return $campaign;
    }

    public function test_campaign_report_keeps_tests_apart_and_hides_people(): void
    {
        $this->campaign('whatsapp', 'live', '2026-05-01 10:00', ['sent', 'delivered', 'read', 'read', 'failed', 'unknown', 'skipped']);
        $this->campaign('whatsapp', 'live', '2026-06-30 23:30', ['read', 'pending']);
        $this->campaign('email', 'live', '2026-06-01 10:00', ['sent', 'sent', 'failed']);
        $this->campaign('whatsapp', 'mock', '2026-06-02 10:00', ['simulated', 'simulated', 'skipped']);
        Campaign::latest('id')->first()->replicate()->fill(['name' => 'Draft', 'status' => 'draft', 'driver' => null, 'started_at' => null])->save();
        $media = User::factory()->create()->assignRole('media_team');
        $page = $this->actingAs($media)->get('/reports/campaigns')->assertOk()->assertDontSee('خفیہ')->assertDontSee('school.test')->assertDontSee('Draft');
        $f = $this->figures($page);
        // Sent, delivered, read, failed, unclear, waiting, left out. Email never claims delivery.
        $this->assertSame(['WhatsApp' => [5, 4, 3, 1, 1, 1, 1], 'Email' => [2, null, null, 1, 0, 0, 0]], collect($f['campaign_totals'])->sortKeysDesc()->all());
        $this->assertSame([4, 3, 2, 1, 1, 0, 1], $f['campaign_live']['C1']);
        $this->assertSame([[2, 0, 1]], array_values($f['campaign_mock']));
        // The last day is included until midnight.
        $june = $this->figures($this->get('/reports/campaigns?from=2026-06-01&to=2026-06-30'));
        $this->assertSame([1, 1, 1, 0, 0, 1, 0], $june['campaign_totals']['WhatsApp']);
        $this->get('/reports/campaigns?from=2026-06-30&to=2026-06-01')->assertSessionHasErrors('to');
        $this->get('/reports/campaigns/export?from=2026-06-01')->assertOk();
        $this->get('/reports/people')->assertForbidden();
    }

    public function test_dashboard_shows_only_what_the_person_may_see(): void
    {
        $this->fixture();
        $this->campaign('whatsapp', 'mock', '2026-06-02 10:00', ['simulated']);
        $this->actingAs($this->boss)->get('/dashboard')->assertInertia(fn ($p) => $p->where('counts.people', 11)->where('counts.former', 4)->where('counts.alumni', 4)
            ->has('recent', 5)->where('imports', [])->where('campaigns.2.rows.0.cells.0.n', 1)->missing('charts')
            ->loadDeferredProps(fn ($p) => $p->has('charts.department.rows', 22)->where('charts.graduation.years.0', ['year' => 1990, 'n' => 2, 'href' => '/people?category=graduate&graduation_year=1990'])));

        $user = $this->departmentUser([['department_id' => $this->department('dars-e-nizami-qism-arabi')->id]]);
        $this->actingAs($user)->get('/dashboard')->assertInertia(fn ($p) => $p->where('counts.people', 2)->has('recent', 2)->where('imports', null)->where('campaigns', null)
            ->loadDeferredProps(fn ($p) => $p->has('charts.department.rows', 1)));

        $media = User::factory()->create()->assignRole('media_team');
        $this->actingAs($media)->get('/dashboard')->assertDontSee('فرد')->assertInertia(fn ($p) => $p->missing('counts.people')->where('recent', null)->where('imports', null)->where('charts', null)->has('campaigns.2.rows', 1));
    }

    public function test_test_and_unknown_figures_never_reach_the_real_totals(): void
    {
        $this->campaign('email', 'mock', '2026-06-02 10:00', ['simulated']);
        $this->assertSame([], Statistics::campaigns()['totals']['rows']);
        $this->assertSame([], Statistics::campaigns()['live']['rows']);
    }

    public function test_an_address_for_saving_only_shows_the_normal_error_page(): void
    {
        $this->actingAs($this->boss)->get('/users/1')->assertStatus(405)->assertInertia(fn ($p) => $p->component('Error')->where('status', 405));
    }
}
