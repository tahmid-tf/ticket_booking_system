<?php

namespace App\Support;

use InvalidArgumentException;

/**
 * Money helpers. All amounts are integers in paisa (1 BDT = 100 paisa);
 * floats are never used for money. Mirrors resources/js/lib/money.ts.
 */
final class Money
{
    private const BANGLA_DIGITS = ['০', '১', '২', '৩', '৪', '৫', '৬', '৭', '৮', '৯'];

    /**
     * Convert a taka amount (e.g. "1250.50" or 1250) to paisa.
     */
    public static function fromTaka(int|string $taka): int
    {
        $taka = trim((string) $taka);

        if (! preg_match('/^-?\d+(\.\d{1,2})?$/', $taka)) {
            throw new InvalidArgumentException("Invalid taka amount [{$taka}].");
        }

        $negative = str_starts_with($taka, '-');
        [$whole, $fraction] = array_pad(explode('.', ltrim($taka, '-')), 2, '0');
        $paisa = ((int) $whole * 100) + (int) str_pad($fraction, 2, '0');

        return $negative ? -$paisa : $paisa;
    }

    /**
     * Format paisa as taka with South Asian grouping: ৳1,25,000 or ৳1,250.50.
     *
     * @param  bool|null  $decimals  null shows decimals only when paisa are non-zero
     */
    public static function format(int $paisa, string $locale = 'en', ?bool $decimals = null, bool $symbol = true): string
    {
        $negative = $paisa < 0;
        $abs = abs($paisa);
        $fraction = $abs % 100;

        $result = self::groupLakh((string) intdiv($abs, 100));

        if ($decimals ?? $fraction !== 0) {
            $result .= '.'.str_pad((string) $fraction, 2, '0', STR_PAD_LEFT);
        }

        if ($locale === 'bn') {
            $result = self::toBanglaDigits($result);
        }

        return ($negative ? '-' : '').($symbol ? '৳' : '').$result;
    }

    /**
     * Group digits as 1,25,00,000 (last three, then pairs).
     */
    public static function groupLakh(string $digits): string
    {
        if (strlen($digits) <= 3) {
            return $digits;
        }

        $lastThree = substr($digits, -3);
        $rest = substr($digits, 0, -3);
        $rest = preg_replace('/\B(?=(\d{2})+(?!\d))/', ',', $rest);

        return $rest.','.$lastThree;
    }

    public static function toBanglaDigits(string $value): string
    {
        return strtr($value, array_combine(range(0, 9), self::BANGLA_DIGITS));
    }
}
