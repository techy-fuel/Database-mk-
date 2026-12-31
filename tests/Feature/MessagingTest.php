<?php

namespace Tests\Feature;

use App\Jobs\SendCampaign;
use App\Models\AudienceSegment;
use App\Models\AuditLog;
use App\Models\Campaign;
use App\Models\CommunicationConsent;
use App\Models\Event;
use App\Models\MessageTemplate;
use App\Models\Person;
use App\Models\Suppression;
use App\Models\User;
use App\Support\Messaging\Audience;
use App\Support\Messaging\Text;
use App\Support\PersonMerger;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\Request as Sent;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Facades\URL;
use Tests\TestCase;

/** All names and numbers are invented. */
class MessagingTest extends TestCase
{
    private User $boss;

    protected function setUp(): void
    {
        parent::setUp();
        Queue::fake();
        Http::preventStrayRequests();
        $this->boss = $this->admin();
    }

    private function adult(string $name, array $contacts, array $change = []): Person
    {
        return $this->addPerson($this->boss, [
            'full_name' => $name, 'father_name' => "والد $name", 'date_of_birth' => '1980-01-01', 'different_person' => true,
            'contacts' => array_map(fn ($c) => ['type' => $c[0], 'value' => $c[1], 'belongs_to' => $c[2] ?? 'self'], $contacts), ...$change,
        ]);
    }

    private function consent(Person $person, array $change = [], int $contact = 0)
    {
        return $this->actingAs($this->boss)->post("/people/$person->id/consents", [
            'contact_id' => $person->contacts()->get()[$contact]->id, 'purposes' => ['promotional'], 'status' => 'granted', 'given_by' => 'self', 'source' => 'Paper form', 'date' => now()->toDateString(), ...$change,
        ]);
    }

    private function template(array $change = []): MessageTemplate
    {
        $this->actingAs($this->boss)->post('/messaging/templates', [
            'channel' => 'whatsapp', 'name' => 'gathering', 'language' => 'en', 'purpose' => 'promotional', 'subject' => null, 'body' => 'Dear {{name}}, you are invited.', 'is_active' => true, ...$change,
        ])->assertSessionHasNoErrors();

        return MessageTemplate::latest('id')->first();
    }

    private function campaign(array $template = [], array $filters = [], array $change = []): Campaign
    {
        $template = $this->template($template);
        $this->post('/messaging/audiences', ['name' => 'All', 'filters' => $filters, 'is_active' => true])->assertSessionHasNoErrors();
        $this->post('/messaging/campaigns', ['name' => 'Invitation', 'segment_id' => AudienceSegment::latest('id')->first()->id, 'template_id' => $template->id, ...$change])->assertSessionHasNoErrors();

        return Campaign::latest('id')->first();
    }

    private function approve(Campaign $campaign, bool $live = false): void
    {
        $this->actingAs($this->boss)->post("/messaging/campaigns/$campaign->id/submit")->assertSessionHasNoErrors();
        $this->post("/messaging/campaigns/$campaign->id/approve", ['live' => $live])->assertSessionHasNoErrors();
    }

    private function work(Campaign $campaign): Campaign
    {
        (new SendCampaign($campaign->id))->handle();

        return $campaign->refresh();
    }

    /** @return array<int, ?string> person id => reason, null when the person would get the message */
    private function plan(MessageTemplate $template): array
    {
        return collect(Audience::plan(Audience::query([], $this->boss), $template))->pluck('reason', 'person_id')->all();
    }

    private function goLive(): void
    {
        config(['messaging.whatsapp' => [...config('messaging.whatsapp'), 'driver' => 'live', 'per_minute' => 1000000, 'phone_number_id' => '111', 'business_account_id' => '222', 'access_token' => 'test-token', 'app_secret' => 'test-secret', 'verify_token' => 'test-verify']]);
        config(['messaging.email.driver' => 'live', 'messaging.email.per_minute' => 1000000, 'mail.default' => 'smtp', 'mail.from.address' => 'office@school.test']);
    }

    private function liveCampaign(int $people = 1): Campaign
    {
        $this->goLive();
        for ($i = 0; $i < $people; $i++) {
            $this->consent($this->adult("نام$i", [['whatsapp', "0300555010$i"]]))->assertSessionHasNoErrors();
        }
        $campaign = $this->campaign();
        $campaign->template->update(['provider_template_id' => '900']);
        $this->fakeMeta(fn ($request) => Http::response(['messages' => [['id' => 'wamid.'.substr($request['to'], -1)]], 'contacts' => [['user_id' => 'PK.7']]]));
        $this->approve($campaign, true);

        return $campaign->refresh();
    }

    private $answer;

    private function fakeMeta(callable $answer): void
    {
        $first = $this->answer === null;
        $this->answer = $answer;
        if ($first) {
            Http::fake([
                'graph.facebook.com/v27.0/900*' => Http::response(['id' => '900', 'status' => 'APPROVED', 'category' => 'MARKETING']),
                'graph.facebook.com/v27.0/111/messages' => fn ($request) => ($this->answer)($request),
            ]);
        }
    }

    private function hook(array $value, string $field = 'messages', string $secret = 'test-secret')
    {
        $body = json_encode(['object' => 'whatsapp_business_account', 'entry' => [['id' => '222', 'changes' => [['field' => $field, 'value' => $value]]]]]);

        return $this->call('POST', '/webhooks/whatsapp', [], [], [], ['HTTP_X_HUB_SIGNATURE_256' => 'sha256='.hash_hmac('sha256', $body, $secret), 'CONTENT_TYPE' => 'application/json'], $body);
    }

    private function reported(string $id, string $status, array $more = []): void
    {
        $this->hook(['statuses' => [['id' => $id, 'status' => $status, 'timestamp' => (string) now()->timestamp, ...$more]]])->assertOk();
    }

    public function test_who_may_receive_what(): void
    {
        $none = $this->adult('الف', [['mobile', '03005550101'], ['email', 'a@school.test']]);
        $yes = $this->adult('ب', [['mobile', '03005550102'], ['email', 'b@school.test']]);
        $notice = $this->adult('ج', [['whatsapp', '03005550103']]);
        $no = $this->adult('د', [['whatsapp', '03005550104'], ['email', 'd@school.test']]);
        $noPhone = $this->adult('ہ', [['landline', '02134567890']]);
        $this->consent($yes)->assertSessionHasNoErrors();
        $this->consent($notice, ['purposes' => ['institutional']])->assertSessionHasNoErrors();
        $this->consent($no, ['purposes' => ['institutional', 'promotional']]);
        $this->consent($no, ['purposes' => ['institutional', 'promotional'], 'status' => 'withdrawn']);
        $this->consent($no, ['purposes' => ['institutional'], 'status' => 'withdrawn'], 1);

        $promotion = $this->template();
        $notices = $this->template(['name' => 'notice', 'purpose' => 'institutional']);
        $mail = $this->template(['channel' => 'email', 'name' => 'Newsletter', 'subject' => 'News']);
        $mailNotice = $this->template(['channel' => 'email', 'name' => 'Notice', 'subject' => 'Notice', 'purpose' => 'institutional']);
        $order = fn ($a, $b, $c, $d, $e) => [$none->id => $a, $yes->id => $b, $notice->id => $c, $no->id => $d, $noPhone->id => $e];
        $this->assertSame($order('no_consent', null, 'no_consent', 'opted_out', 'no_contact'), $this->plan($promotion));
        $this->assertSame($order('no_consent', null, null, 'opted_out', 'no_contact'), $this->plan($notices));
        // Consent on WhatsApp says nothing about email.
        $this->assertSame($order('no_consent', 'no_consent', 'no_contact', 'no_consent', 'no_contact'), $this->plan($mail));
        $this->assertSame($order(null, null, 'no_contact', 'opted_out', 'no_contact'), $this->plan($mailNotice));
    }

    public function test_consent_belongs_to_one_number(): void
    {
        $person = $this->adult('الف', [['whatsapp', '03005550101']]);
        $this->consent($person);
        $template = $this->template();
        $this->assertSame([$person->id => null], $this->plan($template));

        $person->contacts()->first()->update(['value_normalized' => '+923005550199']);
        $this->assertSame([$person->id => 'no_consent'], $this->plan($template));
        // An "unknown" from a later import does not cancel an earlier yes.
        $person->contacts()->first()->update(['value_normalized' => '+923005550101']);
        CommunicationConsent::create(['person_id' => $person->id, 'channel' => 'whatsapp', 'purpose' => 'promotional', 'status' => 'unknown', 'value_normalized' => '+923005550101']);
        $this->assertSame([$person->id => null], $this->plan($template));
    }

    public function test_a_guardian_must_agree_for_children(): void
    {
        $child = $this->adult('الف', [['mobile', '03005550101'], ['mobile', '03005550102', 'guardian']], ['date_of_birth' => now()->subYears(18)->addDay()->toDateString()]);
        $unknownAge = $this->adult('ب', [['mobile', '03005550103']], ['date_of_birth' => null]);
        $teacher = $this->adult('ج', [['mobile', '03005550104']], ['date_of_birth' => null, 'record' => 'employment', 'kind' => 'teacher', 'designation' => 'Teacher']);
        foreach ([$child, $unknownAge] as $person) {
            $this->consent($person)->assertSessionHasErrors('given_by');
        }
        $this->consent($teacher)->assertSessionHasNoErrors();
        // Recorded elsewhere, for example by an import: it still does not count.
        CommunicationConsent::create(['person_id' => $child->id, 'channel' => 'whatsapp', 'purpose' => 'promotional', 'status' => 'granted', 'value_normalized' => '+923005550101', 'given_by' => 'self']);
        $template = $this->template();
        $this->assertSame([$child->id => 'guardian_needed', $unknownAge->id => 'no_consent', $teacher->id => null], $this->plan($template));

        $this->consent($child, ['given_by' => 'guardian'], 1)->assertSessionHasNoErrors();
        $row = collect(Audience::plan(Audience::query([], $this->boss), $template))->firstWhere('person_id', $child->id);
        $this->assertSame('+923005550102', $row['address']);
        // On the 18th birthday their own consent is enough.
        $child->update(['date_of_birth' => now()->subYears(18)->toDateString()]);
        CommunicationConsent::where('given_by', 'guardian')->delete();
        $this->assertNull($this->plan($template)[$child->id]);
    }

    public function test_brothers_with_one_number_get_one_message(): void
    {
        $a = $this->adult('الف', [['mobile', '03005550101', 'guardian']]);
        $b = $this->adult('ب', [['mobile', '03005550101', 'guardian']]);
        $this->consent($a);
        $this->consent($b);
        $this->assertSame([$a->id => null, $b->id => 'same_number'], $this->plan($this->template()));
    }

    public function test_test_mode_runs_everything_but_claims_nothing(): void
    {
        Mail::fake();
        $yes = $this->adult('الف', [['whatsapp', '03005550101']]);
        $this->adult('ب', [['whatsapp', '03005550102']]);
        $this->consent($yes);
        $campaign = $this->campaign();
        $this->approve($campaign);
        Queue::assertPushed(SendCampaign::class);
        $campaign = $this->work($campaign);

        $this->assertSame(['done', 'mock'], [$campaign->status, $campaign->driver]);
        $this->assertEquals(['simulated' => 1, 'skipped' => 1], $campaign->counts());
        $this->assertDatabaseHas('message_logs', ['status' => 'simulated', 'sent_at' => null]);
        Http::assertNothingSent();
        Mail::assertNothingSent();
        $this->get("/messaging/campaigns/$campaign->id")->assertInertia(fn ($p) => $p->where('counts.simulated', 1)->where('reasons.no_consent', 1)->where('recipients.total', 2)->missing('counts.sent'));
        $this->get("/people/$yes->id")->assertInertia(fn ($p) => $p->where('messaging.messages.0.status', 'simulated')->where('messaging.contacts.0.promotional', 'granted')->where('messaging.contacts.0.institutional', null));
        // Switching the channel on later does not turn it into a real one.
        $this->goLive();
        $this->work($campaign);
        Http::assertNothingSent();
    }

    public function test_live_needs_every_setting(): void
    {
        config(['messaging.whatsapp.driver' => 'live', 'messaging.whatsapp.access_token' => 'x', 'messaging.email.driver' => 'live', 'mail.default' => 'log']);
        $this->actingAs($this->boss)->get('/messaging/settings')->assertDontSee('"x"', false)->assertInertia(fn ($p) => $p->where('channels.0.live', false)->where('channels.1.live', false)
            ->where('channels.0.missing', fn ($m) => $m->contains('WHATSAPP_APP_SECRET') && ! $m->contains('WHATSAPP_ACCESS_TOKEN'))->where('channels.1.missing.0', 'MAIL_MAILER'));
        $this->post('/messaging/settings/whatsapp/check')->assertStatus(409);
    }

    public function test_campaign_needs_approval_and_can_be_returned(): void
    {
        $this->consent($this->adult('الف', [['whatsapp', '03005550101']]));
        $campaign = $this->campaign();
        $url = "/messaging/campaigns/$campaign->id";
        $this->post("$url/approve", ['live' => false])->assertStatus(409);
        $this->work($campaign);
        $this->assertSame('draft', $campaign->status);
        $this->post("$url/submit")->assertSessionHasNoErrors();
        $this->put($url, ['name' => 'x'])->assertSessionHasErrors();
        $this->post("$url/return", [])->assertSessionHasErrors('note');
        $this->post("$url/return", ['note' => 'Wrong date'])->assertSessionHasNoErrors();
        $this->assertSame(['draft', 'Wrong date'], [$campaign->refresh()->status, $campaign->note]);
        // The page showed test mode; meanwhile the channel was switched on.
        $this->post("$url/submit");
        $this->goLive();
        $this->post("$url/approve", ['live' => false])->assertSessionHasErrors('campaign');
        $this->post("$url/approve", ['live' => true])->assertSessionHasErrors('campaign');
        $this->assertSame('submitted', $campaign->refresh()->status);
        $this->post("$url/cancel")->assertSessionHasNoErrors();
        $this->post("$url/cancel")->assertStatus(409);
    }

    public function test_media_team_sees_numbers_but_no_people(): void
    {
        $this->consent($this->adult('خفیہ نام', [['whatsapp', '03005550101']]));
        $media = User::factory()->create()->assignRole('media_team');
        $this->actingAs($media)->post('/messaging/audiences', ['name' => 'Mine', 'filters' => ['category' => 'student'], 'is_active' => true])->assertSessionHasNoErrors();
        $segment = AudienceSegment::latest('id')->first();
        $this->assertNull($segment->approved_at);
        $this->get('/messaging/audiences')->assertInertia(fn ($p) => $p->where('segments.data.0.people', null)->has('options.departments', 22));
        $template = $this->template();
        $form = ['name' => 'C', 'segment_id' => $segment->id, 'template_id' => $template->id];
        $this->actingAs($media)->post('/messaging/campaigns', $form)->assertSessionHasErrors('segment_id');
        $this->post("/messaging/audiences/$segment->id/approve")->assertForbidden();

        $this->actingAs($this->boss)->post("/messaging/audiences/$segment->id/approve")->assertSessionHasNoErrors();
        $this->actingAs($media)->post('/messaging/campaigns', $form)->assertSessionHasNoErrors();
        $campaign = Campaign::latest('id')->first();
        $this->post("/messaging/campaigns/$campaign->id/submit")->assertSessionHasNoErrors();
        $this->post("/messaging/campaigns/$campaign->id/approve", ['live' => false])->assertForbidden();
        $this->actingAs($this->boss)->post("/messaging/campaigns/$campaign->id/approve", ['live' => false])->assertSessionHasNoErrors();
        $this->work($campaign);

        $this->actingAs($media)->get("/messaging/campaigns/$campaign->id")->assertDontSee('5550101')->assertDontSee('خفیہ')
            ->assertInertia(fn ($p) => $p->where('counts.simulated', 1)->where('recipients', null));
        $this->get('/messaging/opt-outs')->assertForbidden();
        $this->get('/people')->assertForbidden();
        // Choosing other people needs a new approval; a new name does not.
        $this->put("/messaging/audiences/$segment->id", ['name' => 'Renamed', 'filters' => ['category' => 'student'], 'is_active' => true]);
        $this->assertNotNull($segment->refresh()->approved_at);
        $this->put("/messaging/audiences/$segment->id", ['name' => 'Renamed', 'filters' => [], 'is_active' => true]);
        $this->assertNull($segment->refresh()->approved_at);
    }

    public function test_audience_is_limited_to_what_its_approver_may_see(): void
    {
        $this->adult('الف', []);
        $this->adult('ب', [], ['department_id' => $this->department('dars-e-nizami-qism-arabi')->id]);
        $head = $this->departmentUser([['department_id' => $this->department('darul-ifta')->id]])->givePermissionTo('campaigns.manage', 'campaigns.approve');
        $this->actingAs($head)->post('/messaging/audiences', ['name' => 'All', 'filters' => [], 'is_active' => true]);
        $this->get('/messaging/audiences')->assertInertia(fn ($p) => $p->where('segments.data.0.people', 1));
    }

    public function test_event_announcement(): void
    {
        $this->consent($this->adult('الف', [['whatsapp', '03005550101']]));
        $event = Event::create(['title' => 'Gathering', 'starts_at' => '2027-03-05 18:30', 'location' => null, 'audience' => 'everyone', 'status' => 'planned', 'created_by' => $this->boss->id]);
        $body = ['body' => '{{event_title}} on {{event_time}} at {{event_place}}. Welcome, {{name}}!'];
        $this->actingAs($this->boss)->post('/messaging/templates', ['channel' => 'whatsapp', 'name' => 'x', 'language' => 'en', 'purpose' => 'promotional', 'is_active' => true, ...$body])->assertSessionHasErrors('body');
        $campaign = $this->campaign(['body' => "We announce: $body[body]"]);
        $url = "/messaging/campaigns/$campaign->id";
        $this->post("$url/submit")->assertSessionHasErrors('campaign');
        $this->put($url, [...$campaign->only('name', 'segment_id', 'template_id'), 'event_id' => $event->id])->assertSessionHasNoErrors();
        $this->post("$url/submit")->assertSessionHasErrors('campaign');
        $event->update(['location' => "Main\n   hall"]);
        $this->post("$url/submit")->assertSessionHasNoErrors();
        $template = $campaign->template;
        $values = Text::values($template, Person::first(), $event);
        $this->assertSame('We announce: Gathering on Friday, 5 March 2027, 6:30 pm at Main hall. Welcome, الف!', Text::fill($template->body, $values));
        // Only registered people.
        $this->assertSame(0, Audience::query(['event' => $event->id], $this->boss)->count());
    }

    public function test_templates_are_checked_and_fixed_once_used(): void
    {
        $form = ['channel' => 'whatsapp', 'name' => 'gathering', 'language' => 'en', 'purpose' => 'promotional', 'body' => 'Dear {{name}}, hello.', 'is_active' => true];
        $this->consent($this->adult('الف', [['whatsapp', '03005550101']]));
        $campaign = $this->campaign();
        foreach ([['name' => 'Has Spaces'], ['body' => 'Hi {{nmae}}.'], ['body' => 'Hi {{name}}'], ['subject' => 'x'], ['channel' => 'email', 'subject' => ''], ['name' => 'gathering']] as $bad) {
            $this->post('/messaging/templates', [...$form, ...$bad])->assertSessionHasErrors();
        }
        $url = "/messaging/templates/$campaign->template_id";
        $this->put($url, [...$form, 'body' => 'Dear {{name}}, changed.'])->assertSessionHasNoErrors();
        $this->approve($campaign);
        $this->put($url, [...$form, 'body' => 'Dear {{name}}, too late.', 'is_active' => false]);
        $this->assertSame(['Dear {{name}}, changed.', false], [$campaign->template->refresh()->body, $campaign->template->is_active]);
    }

    public function test_consent_withdrawn_after_approval_stops_the_message(): void
    {
        $person = $this->adult('الف', [['whatsapp', '03005550101']]);
        $this->consent($person);
        $other = $this->adult('ب', [['whatsapp', '03005550102']]);
        $this->consent($other);
        $campaign = $this->campaign();
        $this->approve($campaign);
        // The list is fixed, then one withdraws and the other is archived before their turn.
        $campaign->advance(['approved'], 'sending');
        foreach (Audience::plan(Audience::query([], $this->boss), $campaign->template) as $row) {
            $campaign->recipients()->create([...$row, 'status' => 'pending']);
        }
        $this->consent($person, ['status' => 'withdrawn'])->assertSessionHasNoErrors();
        $other->delete();
        $this->work($campaign);
        $this->assertSame(['opted_out', 'archived'], $campaign->recipients()->orderBy('id')->pluck('reason')->all());
        $this->assertDatabaseCount('message_logs', 0);
    }

    public function test_scheduled_campaign_waits(): void
    {
        $this->consent($this->adult('الف', [['whatsapp', '03005550101']]));
        $campaign = $this->campaign(change: ['scheduled_at' => now()->addDay()->format('Y-m-d\TH:i')]);
        $this->approve($campaign);
        Queue::assertPushed(SendCampaign::class, fn ($job) => $job->delay?->isTomorrow() ?? false);
        $this->assertSame('approved', $this->work($campaign)->status);
        $this->travel(25)->hours();
        $this->assertSame('done', $this->work($campaign)->status);
    }

    public function test_real_whatsapp_message_and_its_reports(): void
    {
        $campaign = $this->work($this->liveCampaign());
        Http::assertSent(fn (Sent $r) => str_ends_with($r->url(), '/111/messages') && $r['to'] === '+923005550100' && $r['template']['name'] === 'gathering' && $r['template']['language']['code'] === 'en'
            && $r['template']['components'][0]['parameters'] === [['type' => 'text', 'parameter_name' => 'name', 'text' => 'نام0']] && $r->hasHeader('Authorization', 'Bearer test-token'));
        $this->assertEquals([['sent' => 1], 'done', 'live'], [$campaign->counts(), $campaign->status, $campaign->driver]);

        $this->reported('wamid.0', 'read');
        $this->reported('wamid.0', 'delivered');
        $this->assertEquals(['read' => 1], $campaign->counts());
        // Running the job again sends nothing twice.
        $this->work($campaign);
        Http::assertSentCount(2);
    }

    public function test_reports_must_be_signed(): void
    {
        $campaign = $this->work($this->liveCampaign());
        $status = ['statuses' => [['id' => 'wamid.0', 'status' => 'read', 'timestamp' => '1']]];
        $this->hook($status, secret: 'wrong')->assertForbidden();
        $this->post('/webhooks/whatsapp', $status)->assertForbidden();
        $this->assertEquals(['sent' => 1], $campaign->counts());
        $this->get('/webhooks/whatsapp?hub_mode=subscribe&hub_verify_token=test-verify&hub_challenge=123')->assertOk()->assertSee('123');
        $this->get('/webhooks/whatsapp?hub_mode=subscribe&hub_verify_token=no&hub_challenge=123')->assertForbidden();
        config(['messaging.whatsapp.app_secret' => null, 'messaging.whatsapp.verify_token' => null]);
        $this->hook($status, secret: '')->assertForbidden();
        $this->get('/webhooks/whatsapp?hub_mode=subscribe&hub_verify_token=&hub_challenge=1')->assertForbidden();
    }

    public function test_failures_are_retried_or_stop_the_campaign(): void
    {
        $campaign = $this->liveCampaign(2);
        $error = fn (int $code, int $http = 400) => fn () => Http::response(['error' => ['code' => $code, 'message' => "Error $code"]], $http);
        // Busy: tried again later, three times at most.
        $this->fakeMeta($error(130429, 429));
        foreach ([1, 2, 3] as $attempt) {
            $this->work($campaign);
            $this->assertSame([$attempt, $attempt], $campaign->recipients()->pluck('attempts')->all());
            $this->work($campaign);
            $this->assertSame($attempt * 2, $campaign->recipients()->withCount('logs')->get()->sum('logs_count'));
            $this->travel(61)->minutes();
        }
        $this->assertEquals([['failed' => 2], 'done'], [$campaign->counts(), $campaign->refresh()->status]);

        // Wrong key: everything stops at the first message and nobody loses their turn.
        $this->post("/messaging/campaigns/$campaign->id/retry")->assertSessionHasNoErrors();
        $this->fakeMeta($error(190, 401));
        $this->work($campaign);
        $this->assertEquals([['pending' => 2], 'paused', 'Error 190 (190)'], [$campaign->counts(), $campaign->status, $campaign->note]);

        $this->post("/messaging/campaigns/$campaign->id/resume")->assertSessionHasNoErrors();
        $this->fakeMeta($error(131026));
        $this->work($campaign);
        $this->assertEquals([['failed' => 2], 'done'], [$campaign->counts(), $campaign->status]);
    }

    public function test_uncertain_messages_are_never_repeated(): void
    {
        $campaign = $this->liveCampaign(2);
        $this->fakeMeta(fn () => throw new ConnectionException('cURL error 28: Operation timed out'));
        $this->work($campaign);
        $this->assertEquals([['unknown' => 2], 'done'], [$campaign->counts(), $campaign->status]);
        $this->post("/messaging/campaigns/$campaign->id/retry")->assertSessionHasErrors('campaign');
        // The report still finds the message, although WhatsApp's answer never reached us.
        $log = $campaign->recipients()->first()->lastLog;
        $this->reported('wamid.late', 'delivered', ['biz_opaque_callback_data' => "log:$log->id"]);
        $this->assertEquals(['delivered' => 1, 'unknown' => 1], $campaign->counts());

        // A worker that died in the middle.
        $campaign->recipients()->where('status', 'unknown')->update(['status' => 'sending']);
        $campaign->recipients()->where('status', 'sending')->first()->lastLog->update(['status' => 'sending']);
        $campaign->advance(['done'], 'sending');
        $this->work($campaign);
        $this->assertEquals(['delivered' => 1, 'unknown' => 1], $campaign->counts());
    }

    public function test_late_failure_reopens_a_finished_campaign(): void
    {
        $campaign = $this->work($this->liveCampaign(2));
        $this->reported('wamid.0', 'failed', ['errors' => [['code' => 131056, 'title' => 'Too fast']]]);
        $this->reported('wamid.1', 'failed', ['errors' => [['code' => 131050, 'title' => 'Stopped']]]);
        $this->assertEquals([['pending' => 1, 'failed' => 1], 'sending'], [$campaign->counts(), $campaign->refresh()->status]);
        // The second person switched off marketing messages in WhatsApp.
        $this->assertSame(1, CommunicationConsent::where(['status' => 'withdrawn', 'purpose' => 'promotional', 'value_normalized' => '+923005550101'])->count());
        $this->travel(1)->hours();
        $this->fakeMeta(fn () => Http::response(['messages' => [['id' => 'wamid.again']]]));
        $this->work($campaign);
        $this->assertEquals([['sent' => 1, 'failed' => 1], 'done'], [$campaign->counts(), $campaign->status]);
    }

    public function test_stop_reply_blocks_everything(): void
    {
        $campaign = $this->work($this->liveCampaign(2));
        [$first, $second] = Person::orderBy('id')->get()->all();
        $this->hook(['messages' => [['from' => '923005550100', 'id' => 'x1', 'text' => ['body' => 'thank you, do not stop']]]])->assertOk();
        $this->assertDatabaseCount('suppressions', 0);
        $stop = ['messages' => [['from' => '923005550100', 'id' => 'x2', 'text' => ['body' => ' Stop. ']]]];
        $this->hook($stop)->assertOk();
        $this->hook($stop)->assertOk();
        // The second hides the number; the message they answer tells who it is.
        $this->hook(['messages' => [['from_user_id' => 'PK.other', 'id' => 'x3', 'context' => ['id' => 'wamid.1'], 'text' => ['body' => 'بند کریں']]]])->assertOk();
        $this->hook(['messages' => [['from_user_id' => 'PK.nobody', 'id' => 'x4', 'text' => ['body' => 'STOP']]]])->assertOk();
        $this->assertSame(['+923005550100', '+923005550101'], Suppression::orderBy('id')->pluck('value_normalized')->all());
        $this->assertSame(1, AuditLog::where('action', 'optout.unmatched')->count());
        $this->assertSame([$first->id => 'opted_out', $second->id => 'opted_out'], $this->plan($campaign->template));

        // New consent is refused until an administrator lifts the block, with a reason; lifting alone is no consent.
        $this->consent($first)->assertSessionHasErrors('contact_id');
        $id = Suppression::first()->id;
        $this->delete("/messaging/opt-outs/$id")->assertSessionHasErrors('reason');
        $this->delete("/messaging/opt-outs/$id", ['reason' => 'Asked again in person'])->assertSessionHasNoErrors();
        $this->assertSame('opted_out', $this->plan($campaign->template)[$first->id]);
        $this->consent($first)->assertSessionHasNoErrors();
        $this->assertNull($this->plan($campaign->template)[$first->id]);
        // The switch inside WhatsApp stops marketing only.
        $this->hook(['user_preferences' => [['wa_id' => '923005550100', 'category' => 'marketing_messages', 'value' => 'stop', 'timestamp' => 1]]], 'user_preferences')->assertOk();
        $this->assertSame('opted_out', $this->plan($campaign->template)[$first->id]);
        $this->assertDatabaseCount('suppressions', 1);
    }

    public function test_template_goes_to_meta_and_its_decision_comes_back(): void
    {
        $this->goLive();
        Http::fake(['graph.facebook.com/v27.0/222/message_templates' => Http::response(['id' => '900', 'status' => 'PENDING', 'category' => 'UTILITY']),
            'graph.facebook.com/v27.0/900*' => Http::response(['id' => '900', 'status' => 'APPROVED', 'category' => 'MARKETING'])]);
        $this->consent($this->adult('الف', [['whatsapp', '03005550101']]), ['purposes' => ['institutional']]);
        $campaign = $this->campaign(['purpose' => 'institutional']);
        $this->post("/messaging/templates/$campaign->template_id/provider")->assertSessionHasNoErrors();
        Http::assertSent(fn (Sent $r) => $r['category'] === 'UTILITY' && $r['parameter_format'] === 'named' && $r['components'][0]['example']['body_text_named_params'][0]['param_name'] === 'name' && str_contains($r['components'][1]['text'], 'STOP'));
        $this->hook(['event' => 'REJECTED', 'message_template_id' => 900, 'reason' => 'INCORRECT_CATEGORY'], 'message_template_status_update')->assertOk();
        $this->assertSame(['REJECTED', 'INCORRECT_CATEGORY'], array_values($campaign->template->refresh()->only('provider_status', 'provider_reason')));
        // Approved, but as marketing: it cannot go out as an institutional notice.
        $this->post("/messaging/campaigns/$campaign->id/submit");
        $this->post("/messaging/campaigns/$campaign->id/approve", ['live' => true])->assertSessionHasErrors('campaign');
    }

    public function test_email_and_its_unsubscribe_link(): void
    {
        $this->goLive();
        config(['mail.mailers.smtp.transport' => 'array']);
        $person = $this->adult('الف', [['email', 'person@school.test']]);
        $this->consent($person);
        $campaign = $this->campaign(['channel' => 'email', 'name' => 'News', 'subject' => 'News for {{name}}', 'body' => "Dear {{name}},\n<b>hello</b>"]);
        $this->approve($campaign, true);
        $this->assertEquals(['sent' => 1], $this->work($campaign)->counts());
        $mail = app('mail.manager')->mailer()->getSymfonyTransport()->messages()->first()->getOriginalMessage();
        $this->assertSame('News for الف', $mail->getSubject());
        $this->assertStringContainsString('&lt;b&gt;hello', $mail->getHtmlBody());
        $link = trim($mail->getHeaders()->get('List-Unsubscribe')->getBodyAsString(), '<> ');
        $link = URL::signedRoute('unsubscribe', ['recipient' => $campaign->recipients()->first()->id, 'lang' => 'en']);
        $this->assertStringContainsString(e($link), $mail->getHtmlBody());

        auth()->logout();
        $this->get(str_replace('lang=en', 'lang=ur', $link))->assertForbidden();
        $this->get($link)->assertOk()->assertDontSee('person@school.test')->assertInertia(fn ($p) => $p->where('address', 'p***@school.test'));
        $this->assertNull($this->plan($campaign->template)[$person->id]);
        // The button inside a mail program.
        $this->post($link, ['List-Unsubscribe' => 'One-Click'])->assertRedirect($link);
        $this->assertSame('opted_out', $this->plan($campaign->template)[$person->id]);
        $this->assertDatabaseCount('suppressions', 0);
        $this->post($link, ['all' => 1]);
        $this->assertDatabaseHas('suppressions', ['channel' => 'email', 'value_normalized' => 'person@school.test']);
    }

    public function test_opt_out_by_hand(): void
    {
        $person = $this->adult('الف', [['whatsapp', '03005550101']]);
        $this->consent($person);
        $this->post('/messaging/opt-outs', ['channel' => 'whatsapp', 'address' => '123', 'reason' => 'Phone call'])->assertSessionHasErrors('address');
        $this->post('/messaging/opt-outs', ['channel' => 'whatsapp', 'address' => '0300 5550101', 'reason' => 'Phone call'])->assertSessionHasNoErrors();
        $this->get('/messaging/opt-outs?search=03005550')->assertInertia(fn ($p) => $p->where('entries.total', 1));
        $this->assertSame([$person->id => 'opted_out'], $this->plan($this->template()));
    }

    public function test_a_no_survives_merging_and_undoing(): void
    {
        $kept = $this->adult('الف', [['whatsapp', '03005550101']]);
        $other = $this->adult('الف', [['whatsapp', '03005550101']]);
        $this->consent($other);
        $this->consent($other, ['status' => 'withdrawn']);
        $this->consent($kept);
        $template = $this->template();
        $this->assertNull($this->plan($template)[$kept->id]);
        $merge = PersonMerger::merge($kept, $other, $this->boss);
        $this->assertSame([$kept->id => 'opted_out'], $this->plan($template));
        PersonMerger::undo($merge, $this->boss);
        $this->assertSame([$kept->id => null, $other->id => 'opted_out'], $this->plan($template));
    }

    public function test_consent_is_recorded_only_within_scope(): void
    {
        $person = $this->adult('الف', [['whatsapp', '03005550101'], ['landline', '02134567890']]);
        $this->consent($person, contact: 1)->assertSessionHasErrors('contact_id');
        $this->consent($person, ['date' => now()->addDay()->toDateString()])->assertSessionHasErrors('date');
        $form = ['contact_id' => $person->contacts()->first()->id, 'purposes' => ['promotional'], 'status' => 'granted', 'given_by' => 'self', 'source' => 'x', 'date' => '2026-01-01'];
        $this->actingAs($this->departmentUser([['department_id' => $this->department('dars-e-nizami-qism-arabi')->id]]))->post("/people/$person->id/consents", $form)->assertNotFound();
        $this->actingAs($this->departmentUser([['department_id' => $this->department('darul-ifta')->id]]))->post("/people/$person->id/consents", $form)->assertSessionHasNoErrors();
    }
}
