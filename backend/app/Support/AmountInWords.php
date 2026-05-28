<?php

namespace App\Support;

class AmountInWords
{
    /** @var array<int, string> */
    private static array $ones = [
        '', 'one', 'two', 'three', 'four', 'five', 'six', 'seven', 'eight', 'nine',
        'ten', 'eleven', 'twelve', 'thirteen', 'fourteen', 'fifteen', 'sixteen',
        'seventeen', 'eighteen', 'nineteen',
    ];

    /** @var array<int, string> */
    private static array $tens = [
        '', '', 'twenty', 'thirty', 'forty', 'fifty', 'sixty', 'seventy', 'eighty', 'ninety',
    ];

    public static function toTaka(float $amount): string
    {
        $whole = (int) round($amount);

        if ($whole === 0) {
            return 'ZERO TAKA ONLY';
        }

        return strtoupper(trim(self::convertIndian($whole))) . ' TAKA ONLY';
    }

    private static function convertIndian(int $n): string
    {
        if ($n >= 10000000) {
            return trim(self::chunk($n, 10000000, 'crore'));
        }
        if ($n >= 100000) {
            return trim(self::chunk($n, 100000, 'lac'));
        }
        if ($n >= 1000) {
            return trim(self::chunk($n, 1000, 'thousand'));
        }
        if ($n >= 100) {
            return trim(self::chunk($n, 100, 'hundred'));
        }

        return self::underHundred($n);
    }

    private static function chunk(int $n, int $divisor, string $label): string
    {
        $head = intdiv($n, $divisor);
        $tail = $n % $divisor;

        $words = self::underHundred($head) . ' ' . $label;
        if ($tail > 0) {
            $words .= ' ' . self::convertIndian($tail);
        }

        return $words;
    }

    private static function underHundred(int $n): string
    {
        if ($n < 20) {
            return self::$ones[$n];
        }

        $ten = intdiv($n, 10);
        $one = $n % 10;

        return trim(self::$tens[$ten] . ($one ? ' ' . self::$ones[$one] : ''));
    }
}
