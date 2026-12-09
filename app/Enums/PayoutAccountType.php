<?php

namespace App\Enums;

enum PayoutAccountType: string
{
    case Bank = 'bank';
    case Bkash = 'bkash';
    case Nagad = 'nagad';

    /**
     * @return list<string>
     */
    public static function values(): array
    {
        return array_column(self::cases(), 'value');
    }
}
