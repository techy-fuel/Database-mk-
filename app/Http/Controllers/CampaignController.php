<?php

namespace App\Http\Controllers;

use App\Jobs\SendCampaign;
use App\Models\AudienceSegment;
use App\Models\AuditLog;
use App\Models\Campaign;
use App\Models\CampaignRecipient;
use App\Models\Event;
use App\Models\MessageTemplate;
use App\Models\Person;
use App\Support\AccessScope;
use App\Support\Messaging\Audience;
use App\Support\Messaging\Channels;
use App\Support\Messaging\Text;
use App\Support\Messaging\WhatsApp;
use App\Support\Permissions;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response;

/**
 * Campaigns are prepared by one permission and released by another. People who may not see personal
 * records get numbers only: how many were reached, and why others were not.
 */
class CampaignController extends Controller
{
    public function index(Request $request): Response
    {
        return Inertia::render('Messaging/Campaigns', [
            'campaigns' => Campaign::with('template', 'segment')->latest('id')->paginate(25)->through(fn (Campaign $c) => [...$this->present($c), 'counts' => $c->counts()]),
            'forEvent' => $request->integer('event') ?: null,
            ...$this->choices(),
        ]);
    }

    public function show(Request $request, int $campaign): Response
    {
        $campaign = Campaign::with('template', 'segment', 'event', 'creator', 'approver')->findOrFail($campaign);
        $user = $request->user();
        $status = $request->validate(['status' => ['nullable', 'string', 'max:12']])['status'] ?? null;

        return Inertia::render('Messaging/Campaign', [
            'campaign' => [
                ...$this->present($campaign), ...$campaign->only('segment_id', 'template_id', 'event_id', 'note'), 'event' => $campaign->event?->title,
                'by' => $campaign->creator->name, 'approver' => $campaign->approver?->name, 'segment_ready' => $this->usable($campaign->segment),
                'started_at' => $campaign->started_at, 'finished_at' => $campaign->finished_at,
            ],
            'template' => $campaign->template->only('subject', 'body', 'language', 'provider_status'),
            'footer' => $campaign->template->channel === 'whatsapp' ? Text::footer($campaign->template) : null,
            'live' => Channels::live($campaign->template->channel),
            'counts' => (object) $campaign->counts(),
            'reasons' => (object) $campaign->recipients()->toBase()->where('status', 'skipped')->groupBy('reason')->selectRaw('reason, count(*) as n')->pluck('n', 'reason')->all(),
            'errors_' => $campaign->recipients()->toBase()->where('campaign_recipients.status', 'failed')
                ->join('message_logs as l', fn ($j) => $j->on('l.campaign_recipient_id', '=', 'campaign_recipients.id')->on('l.attempt', '=', 'campaign_recipients.attempts'))
                ->groupBy('l.error')->selectRaw('l.error, count(*) as n')->orderByDesc('n')->limit(20)->get(),
            'preview' => in_array($campaign->status, ['draft', 'submitted', 'approved']) && $this->usable($campaign->segment)
                ? Inertia::defer(fn () => $this->preview($campaign)) : null,
            'recipients' => $user->can(Permissions::PEOPLE_VIEW) && $campaign->started_at ? CampaignRecipient::where('campaign_id', $campaign->id)
                ->when($status, fn ($q, $v) => $q->where('status', $v))
                ->whereIn('person_id', AccessScope::for($user)->people(Person::query()->withTrashed())->select('people.id'))
                ->with('person', 'lastLog')->orderBy('id')->paginate(50)->withQueryString()->through(fn (CampaignRecipient $r) => [
                    ...$r->only('id', 'person_id', 'address', 'status', 'reason', 'attempts'), 'name' => $r->person->full_name, 'archived' => $r->person->trashed(),
                    'error' => $r->lastLog?->error, 'at' => $r->lastLog ? ($r->lastLog->read_at ?? $r->lastLog->delivered_at ?? $r->lastLog->failed_at ?? $r->lastLog->sent_at) : null,
                ]) : null,
            'filter' => $status,
            ...($campaign->status === 'draft' ? $this->choices() : []),
        ]);
    }

    public function store(Request $request): RedirectResponse
    {
        $campaign = DB::transaction(function () use ($request) {
            $campaign = Campaign::create([...$this->validated($request), 'created_by' => $request->user()->id]);
            AuditLog::record('campaign.created', $campaign, null, $this->snapshot($campaign));

            return $campaign;
        });

        return redirect()->route('campaigns.show', $campaign->id)->with('success', 'saved');
    }

    public function update(Request $request, int $campaign): RedirectResponse
    {
        $data = $this->validated($request);
        DB::transaction(function () use ($campaign, $data) {
            $campaign = $this->in($campaign, ['draft']);
            $old = $this->snapshot($campaign);
            $campaign->update($data);
            if ($old !== $new = $this->snapshot($campaign->refresh())) {
                AuditLog::record('campaign.updated', $campaign, $old, $new);
            }
        });

        return back()->with('success', 'saved');
    }

    /** Only a draft that was never sent for approval or used. */
    public function destroy(int $campaign): RedirectResponse
    {
        DB::transaction(function () use ($campaign) {
            $campaign = $this->in($campaign, ['draft']);
            AuditLog::record('campaign.deleted', $campaign, $this->snapshot($campaign));
            $campaign->delete();
        });

        return redirect()->route('campaigns.index')->with('success', 'removed');
    }

    public function submit(int $campaign): RedirectResponse
    {
        DB::transaction(function () use ($campaign) {
            $campaign = $this->in($campaign, ['draft']);
            $this->ready($campaign);
            $campaign->advance(['draft'], 'submitted', ['note' => null]);
            AuditLog::record('campaign.submitted', $campaign);
        });

        return back()->with('success', 'saved');
    }

    public function approve(Request $request, int $campaign): RedirectResponse
    {
        // What the approver saw on the page. If the channel was switched on in the meantime, they decide again.
        $live = $request->validate(['live' => ['required', 'boolean']])['live'];
        $campaign = Campaign::with('template', 'segment', 'event')->findOrFail($campaign);
        abort_unless($campaign->status === 'submitted', 409);
        $template = $campaign->template;
        $this->ready($campaign);
        $this->ensure((bool) $live === Channels::live($template->channel), 'mode_changed');
        if ($live && $template->channel === 'whatsapp') {
            $this->ensure($template->provider_template_id !== null, 'template_not_approved');
            $problem = WhatsApp::refresh($template);
            $this->ensure($problem === null && $template->provider_status === 'APPROVED', 'template_not_approved');
            // Meta decides what counts as marketing. Then it needs promotional consent here too.
            $this->ensure($template->purpose === 'promotional' || $template->provider_category !== 'MARKETING', 'template_is_marketing');
        }
        $this->ensure($this->preview($campaign)['total'] > 0, 'nobody_reachable');

        DB::transaction(function () use ($request, $campaign, $live, $template) {
            // The filters are copied, so changing the segment later does not change what was approved.
            $approved = $campaign->advance(['submitted'], 'approved', [
                'driver' => $live ? 'live' : 'mock', 'audience' => json_encode(['filters' => $campaign->segment->filters, 'approver' => $campaign->segment->approved_by,
                    'event' => Text::event($template, $campaign->event)]),
                'approved_by' => $request->user()->id, 'approved_at' => now(),
            ]);
            abort_unless($approved, 409);
            AuditLog::record('campaign.approved', $campaign, null, [...$this->snapshot($campaign), 'driver' => $campaign->driver]);
            SendCampaign::dispatch($campaign->id)->delay($campaign->scheduled_at?->isFuture() ? $campaign->scheduled_at : null)->afterCommit();
        });

        return back()->with('success', 'saved');
    }

    /** Back to the person who prepared it, with a reason. */
    public function reject(Request $request, int $campaign): RedirectResponse
    {
        $note = $request->validate(['note' => ['required', 'string', 'max:255']])['note'];
        $campaign = Campaign::findOrFail($campaign);
        abort_unless($campaign->advance(['submitted'], 'draft', ['note' => $note]), 409);
        AuditLog::record('campaign.returned', $campaign, null, ['note' => $note]);

        return back()->with('success', 'saved');
    }

    /** Stops at once. What has been sent cannot be taken back. */
    public function cancel(int $campaign): RedirectResponse
    {
        DB::transaction(function () use ($campaign) {
            $campaign = $this->in($campaign, ['submitted', 'approved', 'sending', 'paused']);
            $campaign->advance([$campaign->status], 'cancelled', ['finished_at' => now()]);
            $campaign->recipients()->where('status', 'pending')->update(['status' => 'skipped', 'reason' => 'cancelled']);
            AuditLog::record('campaign.cancelled', $campaign, null, $campaign->counts());
        });

        return back()->with('success', 'saved');
    }

    public function resume(int $campaign): RedirectResponse
    {
        $campaign = Campaign::with('template', 'event')->findOrFail($campaign);
        // Whoever resumes agrees to the event as it is now.
        $audience = json_encode([...$campaign->audience ?? [], 'event' => Text::event($campaign->template, $campaign->event)]);
        abort_unless($campaign->advance(['paused'], $campaign->started_at ? 'sending' : 'approved', ['note' => null, 'audience' => $audience]), 409);
        AuditLog::record('campaign.resumed', $campaign);
        SendCampaign::dispatch($campaign->id);

        return back()->with('success', 'saved');
    }

    /** Tries failed messages once more. Uncertain ones are left out, because they may have arrived. */
    public function retry(int $campaign): RedirectResponse
    {
        DB::transaction(function () use ($campaign) {
            $campaign = $this->in($campaign, ['done']);
            $ids = $campaign->recipients()->where('status', 'failed')->with('lastLog')->get()->reject(fn ($r) => $r->lastLog->error_code === WhatsApp::STOPPED_MARKETING
                || ($r->lastLog->error_code === WhatsApp::PERSON_LIMIT && $r->lastLog->failed_at->gt(now()->subDay())))->pluck('id');
            $this->ensure($ids->isNotEmpty(), 'nothing_to_retry');
            // One more attempt each, then it stays failed.
            $campaign->recipients()->whereIn('id', $ids)->update(['status' => 'pending', 'next_attempt_at' => null]);
            $campaign->advance(['done'], 'sending', ['finished_at' => null]);
            AuditLog::record('campaign.retried', $campaign, null, ['messages' => $ids->count()]);
            SendCampaign::dispatch($campaign->id)->afterCommit();
        });

        return back()->with('success', 'saved');
    }

    private function in(int $id, array $statuses): Campaign
    {
        $campaign = Campaign::with('template', 'segment', 'event')->lockForUpdate()->findOrFail($id);
        abort_unless(in_array($campaign->status, $statuses), 409);

        return $campaign;
    }

    /** @return array{total: int, reasons: array<string, int>} */
    private function preview(Campaign $campaign): array
    {
        $reasons = [];
        foreach (Audience::plan(Audience::ofSegment($campaign->segment), $campaign->template) as $row) {
            $reasons[$row['reason'] ?? 'ok'] = ($reasons[$row['reason'] ?? 'ok'] ?? 0) + 1;
        }
        $total = $reasons['ok'] ?? 0;
        unset($reasons['ok']);

        return ['total' => $total, 'reasons' => (object) $reasons];
    }

    private function usable(AudienceSegment $segment): bool
    {
        return $segment->is_active && $segment->approved_at !== null;
    }

    private function ready(Campaign $campaign): void
    {
        $this->ensure($this->usable($campaign->segment), 'segment_not_approved');
        $this->ensure($campaign->template->is_active, 'template_off');
        $used = array_intersect(Text::placeholders($campaign->template->subject.$campaign->template->body), Text::EVENT);
        $this->ensure(! $used || $campaign->event, 'event_needed');
        $this->ensure(! in_array('event_place', $used) || filled($campaign->event?->location), 'event_place_needed');
    }

    private function ensure(bool $valid, string $message): void
    {
        if (! $valid) {
            throw ValidationException::withMessages(['campaign' => __("messages.$message")]);
        }
    }

    private function validated(Request $request): array
    {
        $data = $request->validate([
            'name' => ['required', 'string', 'max:255'],
            'segment_id' => ['required', 'integer', Rule::exists('audience_segments', 'id')->where('is_active', true)->whereNotNull('approved_at')],
            'template_id' => ['required', 'integer', Rule::exists('message_templates', 'id')->where('is_active', true)],
            'event_id' => ['nullable', 'integer', 'exists:events,id'],
            'scheduled_at' => ['nullable', 'date_format:Y-m-d\TH:i', 'after:now', 'before:+1 year'],
        ]);

        return [...array_fill_keys(['event_id', 'scheduled_at'], null), ...$data];
    }

    private function choices(): array
    {
        return [
            'segments' => AudienceSegment::where('is_active', true)->whereNotNull('approved_at')->orderBy('name')->get(['id', 'name']),
            'templates' => MessageTemplate::where('is_active', true)->orderBy('name')->get(['id', 'name', 'channel', 'language', 'purpose', 'subject', 'body']),
            'events' => Event::where('starts_at', '>=', now()->subMonth())->orderByDesc('starts_at')->limit(100)->get(['id', 'title']),
        ];
    }

    private function present(Campaign $c): array
    {
        return [
            ...$c->only('id', 'name', 'status', 'driver'), 'scheduled_at' => $c->scheduled_at?->format('Y-m-d\TH:i'),
            'template' => $c->template->name, 'channel' => $c->template->channel, 'purpose' => $c->template->purpose, 'segment' => $c->segment->name,
        ];
    }

    private function snapshot(Campaign $c): array
    {
        return [...$c->only('name', 'segment_id', 'template_id', 'event_id'), 'scheduled_at' => $c->scheduled_at?->format('Y-m-d H:i')];
    }
}
