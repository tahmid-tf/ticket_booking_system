<?php

namespace App\Enums;

/**
 * Define a user's role within one organization. Platform staff roles are assigned
 * separately.
 */
enum OrganizationRole: string
{
    case Owner = 'owner';
    case Manager = 'manager';
    case Finance = 'finance';
    case Scanner = 'scanner';

    /**
     * @return list<string>
     */
    public static function values(): array
    {
        return array_column(self::cases(), 'value');
    }
}
