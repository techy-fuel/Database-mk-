<?php

namespace App\Jobs;

use App\Models\AuditLog;
use App\Models\Campaign;
use App\Models\CampaignRecipient;
use App\Models\MessageLog;
use App\Models\User;
use App\Support\Messaging\Audience;
use App\Support\Messaging\Channels;
use App\Support\Messaging\Delivery;
use App\Support\Messaging\Email;
use App\Support\Messaging\Outcome;
use App\Support\Messaging\Reach;
use App\Support\Messaging\Text;
use App\Support\Messaging\WhatsApp;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Throwable;

/**
 * Sends an approved campaign. It works for under a minute, then puts itself back in the queue, so that
 * imports and other campaigns get their turn. If it dies halfway, nobody receives the message twice.
 */
class SendCampaign implements ShouldQueue
{
    use Queueable;

    private const SECONDS = 45;

    public int $timeout = 600;

    public int $tries = 1;

    public function __construct(private readonly int $campaignId) {}

    public function middleware(): array
    {
        return [new HidesQueryValues];
    }

    public function handle(): void
    {
        $campaign = Campaign::with('template', 'event')->findOrFail($this->campaignId);
        // Only one worker may work on a campaign. Whoever holds the lock continues it.
        $lock = Cache::lock("campaign-$campaign->id", $this->timeout + 60);
        if (! $lock->get()) {
            return;
        }
        try {
            if ($campaign->status === 'approved') {
                $campaign->scheduled_at?->isFuture() ? $next = $campaign->scheduled_at : $this->start($campaign);
            }
            if ($campaign->status === 'sending') {
                $next = $this->send($campaign);
            }
        } finally {
            $lock->release();
        }
        if (isset($next)) {
            self::dispatch($campaign->id)->delay($next);
        }
    }

    public function failed(?Throwable $e): void
    {
        Campaign::find($this->campaignId)?->advance(['approved', 'sending'], 'paused', ['note' => null]);
    }

    /** Fixes the list of recipients, including those who get nothing and why. */
    private function start(Campaign $campaign): void
    {
        DB::transaction(function () use ($campaign) {
            if (! $campaign->advance(['approved'], 'sending', ['started_at' => now(), 'note' => null])) {
                return;
            }
            $people = Audience::query($campaign->audience['filters'], User::withTrashed()->find($campaign->audience['approver']));
            foreach (collect(Audience::plan($people, $campaign->template))->chunk(500) as $chunk) {
                CampaignRecipient::insert($chunk->map(fn ($p) => [
                    ...$p, 'campaign_id' => $campaign->id, 'status' => $p['reason'] ? 'skipped' : 'pending', 'created_at' => now(), 'updated_at' => now(),
                ])->values()->all());
            }
        });
    }

    /** @return int|null seconds until this job has to continue, or null when it is finished or stopped */
    private function send(Campaign $campaign): ?int
    {
        if ($campaign->driver === 'live' && ! Channels::live($campaign->template->channel)) {
            $campaign->advance(['sending'], 'paused', ['note' => __('messages.channel_not_ready')]);

            return null;
        }
        // Left over from a worker that died in the middle: it may have been sent, so it is not repeated.
        foreach (CampaignRecipient::where(['campaign_id' => $campaign->id, 'status' => 'sending'])->with('lastLog')->get() as $stuck) {
            Delivery::record($stuck, $stuck->lastLog, new Outcome('unknown', error: 'The server stopped while sending.'));
        }

        $end = microtime(true) + self::SECONDS;
        $pace = $campaign->driver === 'live' ? 60_000_000 / max(1, config("messaging.{$campaign->template->channel}.per_minute")) : 0;
        do {
            $batch = CampaignRecipient::where(['campaign_id' => $campaign->id, 'status' => 'pending'])
                ->where(fn ($q) => $q->whereNull('next_attempt_at')->orWhere('next_attempt_at', '<=', now()))->orderBy('id')->limit(50)->get();
            // The event's words were approved with the campaign. If somebody changed them, a person decides again.
            $campaign->load('event');
            if (isset($campaign->audience['event']) && $campaign->audience['event'] != Text::event($campaign->template, $campaign->event)) {
                $campaign->advance(['sending'], 'paused', ['note' => __('messages.event_changed')]);

                return null;
            }
            foreach ($batch as $recipient) {
                $began = microtime(true);
                // Somebody may have cancelled it a moment ago.
                if (Campaign::whereKey($campaign->id)->value('status') !== 'sending') {
                    return null;
                }
                if ($began > $end) {
                    return 0;
                }
                $this->one($campaign, $recipient);
                usleep((int) max(0, $pace - (microtime(true) - $began) * 1_000_000));
            }
        } while ($batch->isNotEmpty());

        $pending = CampaignRecipient::where(['campaign_id' => $campaign->id, 'status' => 'pending']);
        if ($pending->exists()) {
            return (int) max(1, now()->diffInSeconds($pending->min('next_attempt_at')));
        }
        if ($campaign->advance(['sending'], 'done', ['finished_at' => now()])) {
            AuditLog::record('campaign.finished', $campaign, null, ['driver' => $campaign->driver, ...$campaign->counts()]);
        }

        return null;
    }

    private function one(Campaign $campaign, CampaignRecipient $recipient): void
    {
        $template = $campaign->template;
        // Consent may have been withdrawn, or the number changed, since the list was made.
        $person = $recipient->person()->withoutTrashed()->with('contacts')->first();
        $reason = $person ? Reach::resolve(collect([$person]), $template->channel, $template->purpose, $recipient->address)[$person->id]['reason'] : 'archived';
        $reason ??= Text::complete($template, $person) ? null : 'missing_detail';
        if ($reason) {
            $recipient->update(['status' => 'skipped', 'reason' => $reason]);

            return;
        }

        // Written down before sending. If the server dies now, we know that this one is uncertain.
        $log = DB::transaction(function () use ($recipient) {
            $recipient->update(['status' => 'sending', 'attempts' => $recipient->attempts + 1]);

            return MessageLog::create(['campaign_recipient_id' => $recipient->id, 'attempt' => $recipient->attempts, 'status' => 'sending']);
        });
        $values = Text::values($template, $person, $campaign->event);
        try {
            $outcome = match (true) {
                $campaign->driver !== 'live' => new Outcome('simulated'),
                $template->channel === 'whatsapp' => WhatsApp::send($template, $recipient->address, $values, $log->id),
                default => Email::send($template, $recipient, $values),
            };
        } catch (Throwable $e) {
            report($e);
            $outcome = new Outcome('unknown', error: 'An unexpected error. See the server log.');
            $campaign->advance(['sending'], 'paused', ['note' => $outcome->error]);
        }
        Delivery::record($recipient, $log, $outcome);
    }
}
