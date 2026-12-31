<?php

namespace App\Support\Messaging;

use App\Jobs\SendCampaign;
use App\Models\Campaign;
use App\Models\CampaignRecipient;
use App\Models\MessageLog;
use Carbon\CarbonInterface;
use Illuminate\Support\Facades\DB;

/** Records what happened to a message: first our own attempt, later the reports WhatsApp sends. */
final class Delivery
{
    /** Reports can arrive twice or in the wrong order; a message never goes back to an earlier state. */
    private const RANK = ['sending' => 0, 'unknown' => 1, 'sent' => 2, 'failed' => 3, 'delivered' => 4, 'read' => 5];

    private const WAIT_MINUTES = [1 => 5, 2 => 60];

    public static function record(CampaignRecipient $recipient, MessageLog $log, Outcome $outcome): void
    {
        DB::transaction(function () use ($recipient, $log, $outcome) {
            [$recipient, $log] = self::lock($recipient->id, $log->id);
            $log->update(['provider_message_id' => $log->provider_message_id ?? $outcome->messageId, 'provider_user_id' => $log->provider_user_id ?? $outcome->userId]);
            if ($log->status !== 'sending') {
                // A report about this message was faster than the answer to our request.
                return;
            }
            match ($outcome->kind) {
                'sent' => self::set($recipient, $log, 'sent', now()),
                'simulated', 'unknown' => self::set($recipient, $log, $outcome->kind, null, $outcome->code, $outcome->error),
                'pause' => self::pause($recipient, $log, $outcome),
                default => self::failed($recipient, $log, $outcome->kind === 'retry', $outcome->code, $outcome->error),
            };
        });
    }

    /** A delivery report from WhatsApp. */
    public static function report(MessageLog $log, string $status, CarbonInterface $at, ?int $code, ?string $error): void
    {
        DB::transaction(function () use ($log, $status, $at, $code, $error) {
            [$recipient, $log] = self::lock($log->campaign_recipient_id, $log->id);
            if (! isset(self::RANK[$status], self::RANK[$log->status]) || self::RANK[$status] <= self::RANK[$log->status]) {
                return;
            }
            if ($status !== 'failed') {
                self::set($recipient, $log, $status, $at);

                return;
            }
            if ($code === WhatsApp::STOPPED_MARKETING) {
                OptOut::withdraw('whatsapp', $recipient->address, ['promotional'], 'whatsapp-setting');
            }
            self::failed($recipient, $log, $code !== null && WhatsApp::classify($code) === 'retry', $code, $error);
        });
    }

    private static function set(CampaignRecipient $recipient, MessageLog $log, string $status, ?CarbonInterface $at, ?int $code = null, ?string $error = null): void
    {
        $log->update(['status' => $status, 'error_code' => $code, 'error' => $error, ...($at ? ["{$status}_at" => $at] : [])]);
        if ($recipient->attempts === $log->attempt) {
            $recipient->update(['status' => $status, 'next_attempt_at' => null]);
        }
    }

    private static function failed(CampaignRecipient $recipient, MessageLog $log, bool $again, ?int $code, ?string $error): void
    {
        self::set($recipient, $log, 'failed', now(), $code, $error);
        if (! $again || $recipient->attempts !== $log->attempt || $recipient->attempts >= config('messaging.max_attempts')) {
            return;
        }
        $campaign = $recipient->campaign;
        if (in_array($campaign->status, ['sending', 'paused', 'done'])) {
            $recipient->update(['status' => 'pending', 'next_attempt_at' => $next = now()->addMinutes(self::WAIT_MINUTES[$recipient->attempts] ?? 60)]);
            // A late report can reopen a campaign that had finished.
            if ($campaign->advance(['done'], 'sending', ['finished_at' => null])) {
                SendCampaign::dispatch($campaign->id)->delay($next)->afterCommit();
            }
        }
    }

    /** The person keeps their place: this attempt is not counted. */
    private static function pause(CampaignRecipient $recipient, MessageLog $log, Outcome $outcome): void
    {
        self::set($recipient, $log, 'failed', now(), $outcome->code, $outcome->error);
        $recipient->update(['status' => 'pending', 'next_attempt_at' => null, 'attempts' => $recipient->attempts - 1]);
        $recipient->campaign->advance(['sending'], 'paused', ['note' => mb_substr(trim("$outcome->error ".($outcome->code ? "($outcome->code)" : '')), 0, 255)]);
    }

    /** @return array{CampaignRecipient, MessageLog} */
    private static function lock(int $recipientId, int $logId): array
    {
        return [CampaignRecipient::lockForUpdate()->findOrFail($recipientId), MessageLog::lockForUpdate()->findOrFail($logId)];
    }
}
