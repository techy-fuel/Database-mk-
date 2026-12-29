<?php

namespace Tests\Feature;

use App\Support\Normalize;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

class NormalizeTest extends TestCase
{
    public static function sameNames(): array
    {
        return [
            'Arabic and Urdu yeh and kaf' => ["\u{0643}\u{0631}\u{064A}\u{0645}", "\u{06A9}\u{0631}\u{06CC}\u{0645}"],
            'two kinds of heh' => ["\u{0637}\u{0647}", "\u{0637}\u{06C1}"],
            'teh marbuta' => ['فاطمة', 'فاطمہ'],
            'vowel marks and tatweel' => ['مُحَمَّــد', 'محمد'],
            'spacing' => ['عبد الرحمن', 'عبدالرحمن'],
            'zero-width characters' => ["عبد\u{200C}الرحمن\u{200F}", 'عبدالرحمن'],
            'madda' => ['آصف', 'اصف'],
            'presentation forms' => ["\u{FEE3}\u{FEA4}\u{FEE4}\u{FEAA}", 'محمد'],
            'Latin case and dots' => ['M. Ali', 'm ali'],
        ];
    }

    #[DataProvider('sameNames')]
    public function test_names_typed_differently_compare_equal(string $a, string $b): void
    {
        $this->assertSame(Normalize::name($a), Normalize::name($b));
        $this->assertNotSame('', Normalize::name($a));
    }

    public function test_phones(): void
    {
        foreach (['0300 1234567', '+92-300-1234567', '3001234567', '00923001234567', '۰۳۰۰۱۲۳۴۵۶۷'] as $typed) {
            $this->assertSame('+923001234567', Normalize::phone($typed), $typed);
        }
        $this->assertSame('+447400123456', Normalize::phone('+44 7400 123456'));
        foreach (['0300123', 'abc', '', null] as $bad) {
            $this->assertNull(Normalize::phone($bad));
        }
    }
}
