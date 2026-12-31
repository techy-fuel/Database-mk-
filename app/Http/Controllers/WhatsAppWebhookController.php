<?php

namespace App\Http\Controllers;

use App\Models\AuditLog;
use App\Models\MessageLog;
use App\Models\MessageTemplate;
use App\Support\Messaging\Delivery;
use App\Support\Messaging\OptOut;
use App\Support\Normalize;
use Carbon\Carbon;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\DB;

/**
 * Reports from WhatsApp: delivered, read, failed, template decisions, and people asking us to stop.
 * Messages people write to the number are only checked for STOP; their text is not stored.
 */
class WhatsAppWebhookController extends Controller
{
    private const STOP = ['stop', 'unsubscribe', 'stopall', 'بند', 'بند کریں', 'بند کرو', 'روکیں', 'روک دیں', 'سٹاپ', 'اسٹاپ'];

    /** Meta calls this once, when the address is entered in its settings. */
    public function verify(Request $request): Response
    {
        $token = (string) config('messaging.whatsapp.verify_token');
        abort_unless($token !== '' && $request->query('hub_mode') === 'subscribe' && hash_equals($token, (string) $request->query('hub_verify_token')), 403);

        return response((string) $request->query('hub_challenge'))->header('Content-Type', 'text/plain');
    }

    public function receive(Request $request): Response
    {
        $body = $request->getContent();
        $secret = (string) config('messaging.whatsapp.app_secret');
        abort_unless($secret !== '' && hash_equals('sha256='.hash_hmac('sha256', $body, $secret), (string) $request->header('X-Hub-Signature-256')), 403);

        DB::transaction(function () use ($body) {
            // Meta repeats a report until it gets an answer, so the same one can arrive several times.
            if (DB::table('webhook_events')->insertOrIgnore(['provider' => 'whatsapp', 'dedupe_key' => hash('sha256', $body), 'created_at' => now()]) === 0) {
                return;
            }
            foreach (json_decode($body, true)['entry'] ?? [] as $entry) {
                foreach ($entry['changes'] ?? [] as $change) {
                    $value = $change['value'] ?? [];
                    match ($change['field'] ?? null) {
                        'messages' => $this->messages($value),
                        'user_preferences' => $this->preferences($value),
                        'message_template_status_update' => $this->template($value),
                        default => null,
                    };
                }
            }
        });

        return response('ok');
    }

    private function messages(array $value): void
    {
        foreach ($value['statuses'] ?? [] as $status) {
            $log = $this->log($status['biz_opaque_callback_data'] ?? null, $status['id'] ?? null);
            if (! $log) {
                continue;
            }
            $log->update(array_filter(['provider_message_id' => $log->provider_message_id ?? $status['id'] ?? null, 'provider_user_id' => $log->provider_user_id ?? $status['recipient_user_id'] ?? null]));
            $error = $status['errors'][0] ?? [];
            Delivery::report($log, (string) ($status['status'] ?? ''), Carbon::createFromTimestamp((int) ($status['timestamp'] ?? time()), config('app.timezone')),
                isset($error['code']) ? (int) $error['code'] : null, isset($error['title']) ? mb_substr($error['title'], 0, 255) : null);
        }
        foreach ($value['messages'] ?? [] as $message) {
            $text = $message['text']['body'] ?? $message['button']['text'] ?? '';
            if (in_array(Normalize::name($text), array_map(Normalize::name(...), self::STOP), true)) {
                $address = $this->address($message['from'] ?? null, $message['from_user_id'] ?? null, $message['context']['id'] ?? null);
                // Nobody we know: an administrator sees it in the audit log and can look it up in WhatsApp.
                $address ? OptOut::everything('whatsapp', $address, 'stop-reply') : AuditLog::record('optout.unmatched');
            }
        }
    }

    /** The switch for marketing messages inside WhatsApp. "Resume" is not taken as consent; that has to be recorded. */
    private function preferences(array $value): void
    {
        foreach ($value['user_preferences'] ?? [] as $preference) {
            if (($preference['value'] ?? null) === 'stop') {
                $address = $this->address($preference['wa_id'] ?? null, $preference['user_id'] ?? null, null);
                $address ? OptOut::withdraw('whatsapp', $address, ['promotional'], 'whatsapp-setting') : AuditLog::record('optout.unmatched');
            }
        }
    }

    private function template(array $value): void
    {
        $reason = $value['reason'] ?? null;
        MessageTemplate::where('channel', 'whatsapp')->where('provider_template_id', (string) ($value['message_template_id'] ?? ''))->update([
            'provider_status' => strtoupper(mb_substr((string) ($value['event'] ?? 'PENDING'), 0, 30)),
            'provider_reason' => $reason && $reason !== 'NONE' ? mb_substr($reason, 0, 255) : null,
        ]);
    }

    private function log(?string $callback, ?string $messageId): ?MessageLog
    {
        return ($messageId ? MessageLog::firstWhere('provider_message_id', $messageId) : null)
            ?? (preg_match('/^log:(\d+)$/', (string) $callback, $m) ? MessageLog::find((int) $m[1]) : null);
    }

    /** People can hide their number from businesses. Then the message they answer, or their id at Meta, tells who it is. */
    private function address(?string $phone, ?string $userId, ?string $repliedTo): ?string
    {
        if ($phone && $normalized = Normalize::phone('+'.ltrim($phone, '+'))) {
            return $normalized;
        }
        $log = ($repliedTo ? MessageLog::firstWhere('provider_message_id', $repliedTo) : null)
            ?? ($userId ? MessageLog::where('provider_user_id', $userId)->latest('id')->first() : null);

        return $log?->recipient->address;
    }
}
