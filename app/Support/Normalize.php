<?php

namespace App\Support;

use libphonenumber\NumberParseException;
use libphonenumber\PhoneNumberFormat;
use libphonenumber\PhoneNumberUtil;
use Normalizer;

/** Turns what people type into a form that can be compared. The typed value is always stored too. */
final class Normalize
{
    /** Letters that look the same, or are used interchangeably, on Urdu and Arabic keyboards. */
    private const LETTERS = [
        'ي' => 'ی', 'ى' => 'ی', 'ئ' => 'ی', 'ك' => 'ک', 'ه' => 'ہ', 'ھ' => 'ہ', 'ة' => 'ہ', 'ۃ' => 'ہ', 'ۂ' => 'ہ',
        'أ' => 'ا', 'إ' => 'ا', 'آ' => 'ا', 'ٱ' => 'ا', 'ؤ' => 'و', 'ۓ' => 'ے', 'ـ' => '',
    ];

    /** Also drops spaces, because "عبد الرحمن" and "عبدالرحمن" are the same name. */
    public static function name(?string $text): string
    {
        $text = Normalizer::normalize((string) $text, Normalizer::FORM_KC) ?: '';
        $text = strtr($text, self::LETTERS);

        return mb_strtolower(preg_replace('/[^\p{L}\p{N}]+/u', '', $text) ?? '');
    }

    /** E.164, for example +923001234567, or null when it is not a possible real number. */
    public static function phone(?string $text): ?string
    {
        $util = PhoneNumberUtil::getInstance();
        try {
            $number = $util->parse((string) $text, config('people.phone_region'));
        } catch (NumberParseException) {
            return null;
        }

        return $util->isValidNumber($number) ? $util->format($number, PhoneNumberFormat::E164) : null;
    }

    public static function contact(string $type, ?string $value): ?string
    {
        return $type === 'email'
            ? (filter_var(trim((string) $value), FILTER_VALIDATE_EMAIL) ? mb_strtolower(trim($value)) : null)
            : self::phone($value);
    }
}
