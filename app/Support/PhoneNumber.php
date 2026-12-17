<?php

namespace App\Support;

/**
 * Bangladesh mobile numbers, normalized to E.164 (+8801XXXXXXXXX).
 * Accepts 01XXXXXXXXX, 8801XXXXXXXXX and +8801XXXXXXXXX with spaces or dashes.
 */
final class PhoneNumber
{
    public static function normalize(?string $input): ?string
    {
        if ($input === null) {
            return null;
        }

        $digits = preg_replace('/\D+/', '', $input);

        if (preg_match('/^(?:880|0)?(1[3-9]\d{8})$/', $digits, $matches) !== 1) {
            return null;
        }

        return '+880'.$matches[1];
    }

    public static function isValid(?string $input): bool
    {
        return self::normalize($input) !== null;
    }

    /**
     * The local form people type, e.g. "01712345678".
     */
    public static function local(string $normalized): string
    {
        return '0'.substr($normalized, 4);
    }

    /**
     * Readable masked form for UI, e.g. "+880 17•• •••678".
     */
    public static function mask(string $normalized): string
    {
        return substr($normalized, 0, 4).' '.substr($normalized, 4, 2).'•• •••'.substr($normalized, -3);
    }
}
