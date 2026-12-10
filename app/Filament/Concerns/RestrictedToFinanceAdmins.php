<?php

namespace App\Filament\Concerns;

/**
 * Settlements and payouts move organizers' money: platform admins and finance only.
 */
trait RestrictedToFinanceAdmins
{
    public static function canAccess(): bool
    {
        return (bool) auth()->user()?->hasAnyRole(['super_admin', 'admin', 'finance']);
    }

    public static function getNavigationGroup(): ?string
    {
        return __('Payouts');
    }
}
