<?php

namespace App\Filament\Concerns;

/**
 * Billing configuration and invoices are for platform admins and finance only.
 */
trait RestrictedToBillingAdmins
{
    public static function canAccess(): bool
    {
        return (bool) auth()->user()?->hasAnyRole(['super_admin', 'admin', 'finance']);
    }

    public static function getNavigationGroup(): ?string
    {
        return __('Billing');
    }
}
