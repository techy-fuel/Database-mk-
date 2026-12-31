<?php

namespace App\Support\Messaging;

use App\Mail\CampaignMessage;
use App\Models\CampaignRecipient;
use App\Models\MessageTemplate;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\URL;
use Symfony\Component\Mailer\Exception\TransportExceptionInterface;
use Symfony\Component\Mime\Exception\RfcComplianceException;

/** Through the mail provider in .env. "Sent" means that provider accepted it; email does not report delivery. */
final class Email
{
    public static function send(MessageTemplate $template, CampaignRecipient $recipient, array $values): Outcome
    {
        $link = URL::signedRoute('unsubscribe', ['recipient' => $recipient->id, 'lang' => $template->language]);
        try {
            $sent = Mail::to($recipient->address)->send(new CampaignMessage(Text::fill($template->subject, $values), Text::fill($template->body, $values), $template->language, $link));
        } catch (RfcComplianceException $e) {
            return new Outcome('failed', error: 'The address is not valid.');
        } catch (TransportExceptionInterface $e) {
            return self::classify((int) $e->getCode(), $e->getMessage());
        }

        // The provider's queue number is unique only there; ours is the address, so nothing is looked up by it.
        return $sent ? new Outcome('sent') : new Outcome('unknown', error: 'The mail provider gave no answer.');
    }

    private static function classify(int $code, string $message): Outcome
    {
        // Never keep the provider's full text: it can repeat the address.
        [$kind, $error] = match (true) {
            str_contains($message, 'Failed to authenticate'), in_array($code, [530, 534, 535]) => ['pause', 'The mail provider refused the user name or password.'],
            str_contains($message, 'Connection could not be established') => ['pause', 'No connection to the mail provider.'],
            $code >= 400 && $code < 500 => ['retry', 'The mail provider asked to try again later.'],
            in_array($code, [550, 551, 552, 553, 554]) => ['failed', 'The mail provider refused this address.'],
            $code >= 500 => ['pause', 'The mail provider refused the message.'],
            default => ['unknown', 'The connection to the mail provider broke off.'],
        };

        return new Outcome($kind, code: $code ?: null, error: $error);
    }
}
