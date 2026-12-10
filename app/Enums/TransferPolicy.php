<?php

namespace App\Enums;

enum TransferPolicy: string
{
    case Allowed = 'allowed';
    case Once = 'once';
    case Disabled = 'disabled';

    /**
     * @return list<string>
     */
    public static function values(): array
    {
        return array_column(self::cases(), 'value');
    }
}
