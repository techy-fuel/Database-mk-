<?php

namespace Tests\Feature;

use App\Jobs\ProcessImport;
use App\Jobs\SendCampaign;
use App\Models\AudienceSegment;
use App\Models\Campaign;
use App\Models\Department;
use App\Models\Event;
use App\Models\ImportBatch;
use App\Models\LoginHistory;
use App\Models\MessageTemplate;
use App\Models\Person;
use App\Models\PersonMerge;
use App\Models\User;
use App\Support\Import\Spreadsheet;
use App\Support\Permissions;
use App\Support\ServerHealth;
use Illuminate\Database\QueryException;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Facades\Storage;
use Spatie\Permission\Models\Role;
use Tests\TestCase;

/** Weaknesses found and closed in the security review of Phase 7, and the server's self-check. */
class SecurityTest extends TestCase
{
    /** @param list<string> $permissions */
    private function custom(string $name, array $permissions, ?Department $department = null): User
    {
        Role::create(['name' => $name, 'guard_name' => 'web'])->syncPermissions($permissions);
        $user = User::factory()->withTwoFactor()->create()->assignRole($name);
        if ($department) {
            $user->scopes()->create(['department_id' => $department->id]);
        }

        return $user;
    }

    private function other(): Department
    {
        return $this->department('dars-e-nizami-qism-arabi');
    }

    /** Studies in Darul Ifta until February, then in the other department. */
    private function transferred(User $admin): Person
    {
        $person = $this->addPerson($admin);
        $student = $person->studentRecords()->first();
        $this->post("/people/$person->id/students/$student->id/move", ['department_id' => $this->other()->id, 'branch_id' => $this->markaz()->id, 'reason' => 'transferred', 'starts_on' => '2026-02-01'])->assertSessionHasNoErrors();
        $this->put("/people/$person->id/students/$student->id/status", ['status' => 'left', 'date' => '2026-03-01', 'leaving_reason' => 'private matter'])->assertSessionHasNoErrors();

        return $person;
    }

    public function test_nobody_can_hand_out_departments_they_do_not_have(): void
    {
        $own = $this->department('darul-ifta');
        $permissions = Role::findByName('department_user')->permissions->pluck('name')->all();
        $manager = $this->custom('office', [...$permissions, Permissions::USERS_VIEW, Permissions::USERS_MANAGE], $own);
        $form = fn (array $scope, string $email = 'new@example.com') => ['name' => 'New', 'email' => $email, 'password' => 'temporary-pass-1', 'is_active' => true, 'roles' => ['department_user'], 'scopes' => [$scope]];

        $this->actingAs($manager)->post('/users', $form(['department_id' => $this->other()->id]))->assertSessionHasErrors('scopes');
        // A whole branch reaches into other departments.
        $this->post('/users', $form(['branch_id' => $this->markaz()->id]))->assertSessionHasErrors('scopes');
        $this->post('/users', $form(['department_id' => $own->id, 'branch_id' => $this->markaz()->id]))->assertSessionHasNoErrors();
        $this->get('/users/create')->assertInertia(fn ($p) => $p->has('departments', 1));

        $wider = $this->departmentUser([['department_id' => $own->id], ['department_id' => $this->other()->id]]);
        $this->get("/users/$wider->id/edit")->assertForbidden();
        $this->put("/users/$wider->id", $form(['department_id' => $own->id], $wider->email))->assertForbidden();
        $this->delete("/users/$wider->id/two-factor")->assertForbidden();
        $this->assertFalse(Hash::check('temporary-pass-1', $wider->fresh()->password));
    }

    public function test_alumni_profile_belongs_to_the_department_of_the_graduation(): void
    {
        $admin = $this->admin();
        $person = $this->addPerson($admin);
        $this->post("/people/$person->id/graduations", ['department_id' => $this->other()->id, 'graduation_year' => 2010])->assertSessionHasNoErrors();
        $this->put("/people/$person->id/alumni", ['occupation' => 'Bookseller', 'organisation' => 'Shop', 'country' => 'GB'])->assertSessionHasNoErrors();
        $this->post("/people/$person->id/engagements", ['type' => 'call', 'occurred_on' => '2026-01-01', 'note' => 'private'])->assertSessionHasNoErrors();
        $note = $person->engagements()->first();

        $user = $this->custom('office', [Permissions::PEOPLE_VIEW, Permissions::PEOPLE_MANAGE, Permissions::PEOPLE_EXPORT], $this->department('darul-ifta'));
        $this->actingAs($user)->put("/people/$person->id/alumni", ['occupation' => 'Changed'])->assertNotFound();
        $this->delete("/people/$person->id/engagements/$note->id")->assertNotFound();
        $this->get('/people?occupation=Book')->assertInertia(fn ($p) => $p->has('people.data', 0));
        $this->get('/people?country=GB')->assertInertia(fn ($p) => $p->has('people.data', 0));
        $file = $this->get('/people/export?columns[]=full_name&columns[]=occupation&columns[]=country')->baseResponse->getFile()->getPathname();
        $this->assertStringNotContainsString('Bookseller', json_encode(iterator_to_array(Spreadsheet::rows($file, 0))));

        $graduated = $this->departmentUser([['department_id' => $this->other()->id]]);
        $this->actingAs($graduated)->get('/people?occupation=Book')->assertInertia(fn ($p) => $p->has('people.data', 1));
        $this->put("/people/$person->id/alumni", ['occupation' => 'Teacher'])->assertSessionHasNoErrors()->assertRedirect();
    }

    public function test_a_former_department_does_not_learn_what_happened_later(): void
    {
        $person = $this->transferred($this->admin());
        $user = $this->custom('office', [Permissions::PEOPLE_VIEW, Permissions::PEOPLE_EXPORT], $this->department('darul-ifta'));
        $this->actingAs($user)->get("/people/$person->id")->assertDontSee('private matter')
            ->assertInertia(fn ($p) => $p->where('students.0.status', 'moved')->where('students.0.left_on', null)->where('students.0.leaving_reason', null));
        $this->get('/people')->assertInertia(fn ($p) => $p->where('people.data.0.records.0.status', 'moved'));
        $file = $this->get('/people/export?columns[]=status')->baseResponse->getFile()->getPathname();
        $this->assertSame(['Moved to another department'], array_values(iterator_to_array(Spreadsheet::rows($file, 0)))[1]);

        $now = $this->departmentUser([['department_id' => $this->other()->id]]);
        $this->actingAs($now)->get("/people/$person->id")->assertInertia(fn ($p) => $p->where('students.0.status', 'left')->where('students.0.leaving_reason', 'private matter'));
    }

    public function test_a_former_department_cannot_restore_an_archived_person(): void
    {
        $person = $this->transferred($this->admin());
        $person->delete();
        $keeper = $this->custom('keeper', [Permissions::PEOPLE_VIEW, Permissions::PEOPLE_ARCHIVE], $this->department('darul-ifta'));
        $this->actingAs($keeper)->put("/people/$person->id/restore")->assertNotFound();
        $this->assertTrue($person->fresh()->trashed());
        $keeper->scopes()->update(['department_id' => $this->other()->id]);
        $this->put("/people/$person->id/restore")->assertRedirect();
        $this->assertFalse($person->fresh()->trashed());
    }

    public function test_a_merge_is_undone_by_its_author_or_someone_who_sees_everybody(): void
    {
        $admin = $this->admin();
        [$a, $b] = [$this->addPerson($admin), $this->addPerson($admin, ['different_person' => true])];
        $pair = DB::table('duplicate_candidates')->first();
        $this->post("/duplicates/$pair->id/merge", ['keep' => $a->id])->assertSessionHasNoErrors();
        $merge = PersonMerge::firstOrFail();
        $user = $this->custom('merger', [Permissions::PEOPLE_VIEW, Permissions::PEOPLE_MANAGE, Permissions::PEOPLE_MERGE], $this->department('darul-ifta'));
        $this->actingAs($user)->post("/merges/$merge->id/undo")->assertNotFound();
        $this->get("/people/$a->id")->assertInertia(fn ($p) => $p->where('merges', []));
        $this->actingAs($admin)->post("/merges/$merge->id/undo")->assertRedirect()->assertSessionHasNoErrors();
        $this->assertFalse(Person::withTrashed()->find($b->id)->trashed());
    }

    public function test_event_changed_after_approval_stops_the_campaign(): void
    {
        Queue::fake();
        $this->addPerson($this->admin(), ['date_of_birth' => '1980-01-01', 'contacts' => [['type' => 'email', 'value' => 'a@school.test', 'belongs_to' => 'self']]]);
        $form = ['title' => 'Gathering', 'starts_at' => '2027-03-01T10:00', 'audience' => 'everyone', 'status' => 'planned'];
        $this->post('/events', $form)->assertSessionHasNoErrors();
        $event = Event::first();
        $this->post('/messaging/templates', ['channel' => 'email', 'name' => 'n', 'language' => 'en', 'purpose' => 'institutional', 'subject' => '{{event_title}}', 'body' => 'x', 'is_active' => true])->assertSessionHasNoErrors();
        $this->post('/messaging/audiences', ['name' => 'All', 'filters' => [], 'is_active' => true])->assertSessionHasNoErrors();
        $this->post('/messaging/campaigns', ['name' => 'c', 'segment_id' => AudienceSegment::first()->id, 'template_id' => MessageTemplate::first()->id, 'event_id' => $event->id])->assertSessionHasNoErrors();
        $campaign = Campaign::first();
        $this->post("/messaging/campaigns/$campaign->id/submit");
        $this->post("/messaging/campaigns/$campaign->id/approve", ['live' => false])->assertSessionHasNoErrors();

        $this->put("/events/$event->id", [...$form, 'title' => 'Something else'])->assertSessionHasNoErrors();
        (new SendCampaign($campaign->id))->handle();
        $this->assertSame(['paused', ['pending' => 1]], [$campaign->refresh()->status, $campaign->counts()]);
        $this->assertStringContainsString('changed', $campaign->note);
        // Whoever may approve looks at it again and continues. A place the message does not mention changes nothing.
        $this->post("/messaging/campaigns/$campaign->id/resume")->assertSessionHasNoErrors();
        $this->put("/events/$event->id", [...$form, 'title' => 'Something else', 'location' => 'Hall'])->assertSessionHasNoErrors();
        (new SendCampaign($campaign->id))->handle();
        $this->assertSame(['done', ['simulated' => 1]], [$campaign->refresh()->status, $campaign->counts()]);
    }

    public function test_audit_log_hides_personal_details_from_those_who_may_not_see_people(): void
    {
        $this->addPerson($this->admin(), ['notes' => 'delicate']);
        $auditor = $this->custom('auditor', [Permissions::AUDIT_VIEW]);
        $this->actingAs($auditor)->get('/activity/audit?action=person.created')->assertOk()->assertDontSee('delicate')
            ->assertInertia(fn ($p) => $p->where('entries.data.0.hidden', true)->where('entries.data.0.new', null));
        $this->actingAs($this->admin())->get('/activity/audit?action=person.created')->assertSee('delicate');
    }

    public function test_other_spellings_of_an_email_give_no_extra_attempts(): void
    {
        User::factory()->create(['email' => 'office@school.test', 'password' => 'correct-password-1']);
        $this->post('/login', ['email' => 'óffice@school.test', 'password' => 'correct-password-1']);
        $this->assertGuest();
        foreach (['office', 'öffice', 'offíce', 'officé'] as $name) {
            $this->post('/login', ['email' => "$name@school.test", 'password' => 'wrong']);
        }
        $this->post('/login', ['email' => 'ôffice@school.test', 'password' => 'correct-password-1'])->assertStatus(429);
        $this->assertGreaterThan(0, LoginHistory::where('event', 'failed')->count());
        $this->travel(2)->minutes();
        $this->post('/login', ['email' => 'Office@school.test', 'password' => 'correct-password-1']);
        $this->assertAuthenticated();
    }

    public function test_a_far_too_long_city_is_reported_and_blocks_nothing(): void
    {
        Storage::fake();
        $path = tempnam(sys_get_temp_dir(), 'i');
        Spreadsheet::write($path, [['Name', 'City'], ['Ahmad', str_repeat('x', 300)], ['Bilal', 'Lahore']]);
        $this->actingAs($this->admin())->post('/imports', ['file' => new UploadedFile($path, 'a.xlsx', null, null, true)])->assertSessionHasNoErrors();
        $batch = ImportBatch::first();
        $this->post("/imports/$batch->id/check", ['kind' => 'student', 'sheet' => 0, 'header_row' => 1, 'date_order' => 'dmy', 'add_cities' => true, 'columns' => ['full_name', 'city'],
            'defaults' => ['department_id' => $this->department('darul-ifta')->id, 'branch_id' => $this->markaz()->id, 'starts_on' => '2026-01-10', 'status' => 'active']])->assertSessionHasNoErrors();
        $this->post("/imports/$batch->id/approve")->assertSessionHasNoErrors();
        $this->assertSame('done', $batch->refresh()->status);
        $this->assertSame(1, $batch->counts()['imported']);
        $this->assertSame(1, Person::count());
    }

    public function test_failed_jobs_and_logs_keep_no_personal_values(): void
    {
        $error = fn () => DB::table('people')->insert(['id' => 1, 'full_name' => 'delicate name', 'no_such_column' => 1]);
        foreach ([new ProcessImport(1), new SendCampaign(1)] as $job) {
            try {
                $job->middleware()[0]->handle($job, $error);
                $this->fail('No error');
            } catch (\RuntimeException $e) {
                $this->assertNotInstanceOf(QueryException::class, $e);
                $this->assertStringNotContainsString('delicate', (string) $e);
            }
        }
        $this->app->detectEnvironment(fn () => 'production');
        Log::spy();
        try {
            $error();
        } catch (QueryException $e) {
            $this->assertStringContainsString('delicate', $e->getMessage());
            report($e);
        }
        Log::shouldHaveReceived('error')->once()->withArgs(fn ($message, $context) => ! str_contains($message.json_encode($context), 'delicate') && $context['code'] === 1054);
    }

    public function test_health_check_notices_backup_worker_and_failed_jobs(): void
    {
        $mark = storage_path('app/last-backup');
        $before = is_file($mark) ? file_get_contents($mark) : null;
        try {
            file_put_contents($mark, now()->subHours(31)->timestamp);
            $this->assertSame(['backup'], ServerHealth::problems());
            file_put_contents($mark, now()->timestamp);
            $this->assertSame([], ServerHealth::problems());

            $job = ['queue' => 'default', 'payload' => '{}', 'attempts' => 0, 'created_at' => time()];
            DB::table('jobs')->insert([...$job, 'available_at' => now()->subMinutes(11)->timestamp]);
            $this->assertSame(['worker'], ServerHealth::problems());
            // Busy with a long import, so the others wait.
            DB::table('jobs')->insert([...$job, 'available_at' => now()->subMinutes(20)->timestamp, 'reserved_at' => now()->subMinutes(15)->timestamp]);
            $this->assertSame([], ServerHealth::problems());
            DB::table('failed_jobs')->insert(['uuid' => 'x', 'connection' => 'database', 'queue' => 'default', 'payload' => '{}', 'exception' => 'x']);
            $this->assertSame(['failed_jobs'], ServerHealth::problems());
        } finally {
            $before === null ? unlink($mark) : file_put_contents($mark, $before);
        }

        $this->admin();
        config(['app.debug' => true]);
        $this->assertContains('debug', ServerHealth::settings());
        $this->assertNotContains('administrator', ServerHealth::settings());
        $this->artisan('app:check')->expectsOutputToContain('APP_DEBUG must be')->assertFailed();
    }

    public function test_health_warnings_are_for_administrators_on_the_live_server(): void
    {
        DB::table('failed_jobs')->insert(['uuid' => 'x', 'connection' => 'database', 'queue' => 'default', 'payload' => '{}', 'exception' => 'x']);
        $this->actingAs($this->admin())->get('/dashboard')->assertInertia(fn ($p) => $p->where('health', []));
        $this->app->detectEnvironment(fn () => 'production');
        $this->get('/dashboard')->assertInertia(fn ($p) => $p->has('health', fn ($h) => $h->etc())->etc())->assertSee('background task has failed');
        $this->actingAs($this->departmentUser())->get('/dashboard')->assertInertia(fn ($p) => $p->where('health', []));
    }
}
