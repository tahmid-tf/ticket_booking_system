<?php

namespace App\Enums;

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
