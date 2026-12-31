<?php

namespace App\Support\Messaging;

use App\Models\Event;
use App\Models\MessageTemplate;
use App\Models\Person;

/** Fills the {{placeholders}} of a template. */
final class Text
{
    public const PERSON = ['name', 'father_name'];

    public const EVENT = ['event_title', 'event_time', 'event_place'];

    /** Added to every WhatsApp template. At most 60 characters. */
    private const FOOTER = ['en' => 'Reply STOP to stop these messages.', 'ur' => 'پیغامات بند کرنے کے لیے STOP لکھ کر بھیجیں۔'];

    /** @return list<string> every {{...}} in the text, also unknown ones */
    public static function placeholders(string $text): array
    {
        preg_match_all('/\{\{(.*?)\}\}/su', $text, $found);

        return array_values(array_unique($found[1]));
    }

    public static function complete(MessageTemplate $template, Person $person): bool
    {
        return filled($person->father_name) || ! in_array('father_name', self::placeholders($template->subject.$template->body));
    }

    /** What a campaign says about its event. Kept at approval and compared before sending. */
    public static function event(MessageTemplate $template, ?Event $event): ?array
    {
        return $event ? ['status' => $event->status, ...array_diff_key(self::values($template, new Person(['full_name' => '', 'father_name' => '']), $event), array_flip(self::PERSON))] : null;
    }

    /** @return array<string, string> only the values this template uses */
    public static function values(MessageTemplate $template, Person $person, ?Event $event): array
    {
        $all = [
            'name' => $person->full_name, 'father_name' => $person->father_name, 'event_title' => $event?->title, 'event_place' => $event?->location,
            'event_time' => $event?->starts_at->locale($template->language)->translatedFormat($template->language === 'ur' ? 'l، j F Y، g:i A' : 'l, j F Y, g:i a'),
        ];
        // WhatsApp refuses line breaks and long gaps inside a value.
        $clean = fn ($value) => trim(preg_replace('/\s+/u', ' ', (string) $value));

        return array_map($clean, array_intersect_key($all, array_flip(self::placeholders($template->subject.$template->body))));
    }

    public static function fill(string $text, array $values): string
    {
        return preg_replace_callback('/\{\{(.*?)\}\}/su', fn ($m) => $values[$m[1]] ?? $m[0], $text);
    }

    public static function footer(MessageTemplate $template): string
    {
        return self::FOOTER[$template->language];
    }
}
