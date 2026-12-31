<?php

namespace App\Support\Messaging;

final class Channels
{
    public const ALL = ['whatsapp', 'email'];

    /** Contact types that can be reached on a channel, best first. */
    public const TYPES = ['whatsapp' => ['whatsapp', 'mobile'], 'email' => ['email']];

    /** Real messages are possible only when the channel is switched on and fully set up. */
    public static function live(string $channel): bool
    {
        return config("messaging.$channel.driver") === 'live' && self::missing($channel) === [];
    }

    /** @return list<string> names of the .env settings that still have to be filled in, never their values */
    public static function missing(string $channel): array
    {
        if ($channel === 'whatsapp') {
            $needed = ['phone_number_id', 'business_account_id', 'access_token', 'app_secret', 'verify_token'];

            return array_values(array_map(fn ($key) => 'WHATSAPP_'.strtoupper($key), array_filter($needed, fn ($key) => blank(config("messaging.whatsapp.$key")))));
        }

        return array_values(array_filter([
            // These two only write to a file or to memory.
            in_array(config('mail.default'), ['log', 'array', null]) ? 'MAIL_MAILER' : null,
            blank(config('mail.from.address')) || str_ends_with(config('mail.from.address'), '@example.com') ? 'MAIL_FROM_ADDRESS' : null,
        ]));
    }

    public static function of(string $contactType): ?string
    {
        return match ($contactType) {
            'email' => 'email', 'mobile', 'whatsapp' => 'whatsapp', default => null,
        };
    }
}
