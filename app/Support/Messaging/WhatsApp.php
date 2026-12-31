<?php

namespace App\Support\Messaging;

use App\Models\MessageTemplate;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\PendingRequest;
use Illuminate\Http\Client\Response;
use Illuminate\Support\Facades\Http;

/**
 * The official WhatsApp Business Platform (Cloud API) of Meta, and nothing else.
 * https://developers.facebook.com/documentation/business-messaging/whatsapp/
 */
final class WhatsApp
{
    /** Meta is busy, or this number received something seconds ago. */
    private const RETRY = [1, 2, 4, 80007, 130429, 131000, 131016, 131056, 131057, 133004];

    /** Wrong key, account restricted, unpaid, or the template no longer usable: the next message would fail too. */
    private const PAUSE = [0, 3, 10, 100, 190, 368, 131031, 131042, 131048, 132000, 132001, 132007, 132012, 132015, 132016, 132018, 133010];

    /** The person switched off marketing messages from us inside WhatsApp. */
    public const STOPPED_MARKETING = 131050;

    /** Meta limits marketing messages per person. It says to wait at least a day. */
    public const PERSON_LIMIT = 131049;

    public static function send(MessageTemplate $template, string $to, array $values, int $logId): Outcome
    {
        $parameters = array_map(fn ($name) => ['type' => 'text', 'parameter_name' => $name, 'text' => $values[$name]], array_keys($values));
        try {
            $response = self::http()->post(config('messaging.whatsapp.phone_number_id').'/messages', [
                'messaging_product' => 'whatsapp', 'recipient_type' => 'individual', 'to' => $to, 'type' => 'template',
                'template' => [
                    'name' => $template->name, 'language' => ['code' => $template->language],
                    'components' => $parameters ? [['type' => 'body', 'parameters' => $parameters]] : [],
                ],
                // Comes back with every delivery report, so a report finds its message even if our answer got lost.
                'biz_opaque_callback_data' => "log:$logId",
            ]);
        } catch (ConnectionException $e) {
            // Only when no connection was made is it certain that nothing was sent.
            return preg_match('/cURL error (5|6|7|35|60)\b/', $e->getMessage())
                ? new Outcome('retry', error: 'No connection to WhatsApp.') : new Outcome('unknown', error: 'WhatsApp did not answer in time.');
        }
        if ($response->successful() && $response->json('messages.0.id')) {
            return new Outcome('sent', $response->json('messages.0.id'), $response->json('contacts.0.user_id'));
        }
        $code = $response->json('error.code');

        return $code === null ? new Outcome($response->status() === 429 ? 'retry' : 'unknown', error: "HTTP {$response->status()}")
            : new Outcome(self::classify((int) $code), code: (int) $code, error: self::reason($response));
    }

    public static function classify(int $code): string
    {
        return match (true) {
            in_array($code, self::RETRY) => 'retry',
            in_array($code, self::PAUSE), $code >= 200 && $code <= 299 => 'pause',
            default => 'failed',
        };
    }

    /** Sends a template to Meta for approval. Returns an error, or null. */
    public static function submit(MessageTemplate $template): ?string
    {
        $names = Text::placeholders($template->body);
        $examples = ['name' => 'Ahmad Ali', 'father_name' => 'Mahmood', 'event_title' => 'Annual gathering', 'event_time' => 'Friday, 5 March 2027, 6:30 pm', 'event_place' => 'Main hall'];
        $body = ['type' => 'BODY', 'text' => $template->body];
        if ($names) {
            $body['example'] = ['body_text_named_params' => array_map(fn ($n) => ['param_name' => $n, 'example' => $examples[$n]], $names)];
        }

        return self::apply($template, fn () => self::http()->post(config('messaging.whatsapp.business_account_id').'/message_templates', [
            'name' => $template->name, 'language' => $template->language, 'category' => $template->purpose === 'promotional' ? 'MARKETING' : 'UTILITY',
            ...($names ? ['parameter_format' => 'named'] : []),
            'components' => [$body, ['type' => 'FOOTER', 'text' => Text::footer($template)]],
        ]));
    }

    /** Asks Meta for the current decision. */
    public static function refresh(MessageTemplate $template): ?string
    {
        return self::apply($template, fn () => self::http()->get($template->provider_template_id, ['fields' => 'id,status,category,rejected_reason']));
    }

    /** @return array{ok: bool, detail: string} */
    public static function check(): array
    {
        try {
            $response = self::http()->get(config('messaging.whatsapp.phone_number_id'), ['fields' => 'display_phone_number,verified_name']);
        } catch (ConnectionException) {
            return ['ok' => false, 'detail' => 'No connection to WhatsApp.'];
        }

        return $response->successful()
            ? ['ok' => true, 'detail' => $response->json('verified_name').' '.$response->json('display_phone_number')]
            : ['ok' => false, 'detail' => self::reason($response)];
    }

    private static function apply(MessageTemplate $template, callable $request): ?string
    {
        try {
            $response = $request();
        } catch (ConnectionException) {
            return 'No connection to WhatsApp.';
        }
        if (! $response->successful() || ! $response->json('id')) {
            return self::reason($response);
        }
        $rejected = $response->json('rejected_reason');
        $template->update([
            'provider_template_id' => $response->json('id'),
            'provider_status' => strtoupper((string) $response->json('status', 'PENDING')),
            'provider_category' => strtoupper((string) $response->json('category')) ?: $template->provider_category,
            'provider_reason' => $rejected && $rejected !== 'NONE' ? mb_substr($rejected, 0, 255) : null,
        ]);

        return null;
    }

    /** Meta's own explanation, without the request, which holds a phone number. */
    private static function reason(Response $response): string
    {
        $error = $response->json('error') ?? [];

        return mb_substr($error['error_user_msg'] ?? $error['error_data']['details'] ?? $error['message'] ?? "HTTP {$response->status()}", 0, 255);
    }

    private static function http(): PendingRequest
    {
        return Http::baseUrl('https://graph.facebook.com/'.config('messaging.whatsapp.version'))
            ->withToken(config('messaging.whatsapp.access_token'))->acceptJson()->connectTimeout(10)->timeout(30);
    }
}
