<?php

namespace App\Filament\Concerns;

/**
 * Check individual actions when several staff roles can open the same admin page.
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
