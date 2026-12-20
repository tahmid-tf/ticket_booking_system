<?php

namespace App\Enums;

/**
 * Choose who pays the ticket fees. Passing them on increases the buyer price, while
 * absorbing them reduces the organizer's proceeds.
 */
enum FeeMode: string
{
    case PassOn = 'pass_on';
    case Absorb = 'absorb';

    /**
     * @return list<string>
     */
    public static function values(): array
    {
        return array_column(self::cases(), 'value');
    }
}
