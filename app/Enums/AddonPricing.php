<?php

namespace App\Enums;

enum AddonPricing: string
{
    case PerEvent = 'per_event';
    case PerUnit = 'per_unit';

    /**
     * @return list<string>
     */
    public static function values(): array
    {
        return array_column(self::cases(), 'value');
    }
}
