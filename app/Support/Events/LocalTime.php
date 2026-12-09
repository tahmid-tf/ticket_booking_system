<?php

namespace App\Support\Events;

use Carbon\CarbonImmutable;
use Carbon\CarbonInterface;

/**
 * Converts between UTC timestamps and the "Y-m-d\TH:i" local values used by
 * datetime inputs, in the display timezone (Asia/Dhaka).
 */
final class LocalTime
{
    public static function toInput(?CarbonInterface $time): ?string
    {
        return $time?->copy()->timezone(self::zone())->format('Y-m-d\TH:i');
    }

    public static function fromInput(?string $value): ?CarbonImmutable
    {
        return filled($value) ? CarbonImmutable::parse($value, self::zone())->utc() : null;
    }

    private static function zone(): string
    {
        return config('brand.display_timezone', 'Asia/Dhaka');
    }
}
