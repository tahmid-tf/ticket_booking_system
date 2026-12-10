<?php

namespace App\Filament\Concerns;

/**
 * Role checks for individual actions inside resources that several roles can open.
 */
final class ChecksStaffRoles
{
    /**
     * Refunds, adjustments and payouts move money: finance and platform admins.
     */
    public static function canMoveMoney(): bool
    {
        return (bool) auth()->user()?->hasAnyRole(['super_admin', 'admin', 'finance']);
    }

    public static function canImpersonate(): bool
    {
        return (bool) auth()->user()?->hasAnyRole(['super_admin', 'admin']);
    }
}
