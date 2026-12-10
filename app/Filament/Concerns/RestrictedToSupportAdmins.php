<?php

namespace App\Filament\Concerns;

/**
 * Day-to-day platform operations: organizers, events, catalogue, content and logs.
 */
trait RestrictedToSupportAdmins
{
    public static function canAccess(): bool
    {
        return (bool) auth()->user()?->hasAnyRole(['super_admin', 'admin', 'support']);
    }
}
