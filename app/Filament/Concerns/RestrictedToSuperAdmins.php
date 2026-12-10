<?php

namespace App\Filament\Concerns;

/**
 * Staff and role management: super admins only.
 */
trait RestrictedToSuperAdmins
{
    public static function canAccess(): bool
    {
        return (bool) auth()->user()?->hasRole('super_admin');
    }
}
