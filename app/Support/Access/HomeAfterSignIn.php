<?php

namespace App\Support\Access;

use App\Enums\OrganizationRole;
use App\Models\User;

/**
 * Where someone lands after signing in: admins go to the admin panel,
 * gate staff to check-in, organizers to their dashboard, everyone else home.
 */
final class HomeAfterSignIn
{
    public static function url(User $user): string
    {
        if ($user->hasAnyRole(User::ADMIN_ROLES)) {
            return route('filament.admin.pages.dashboard');
        }

        if (self::onlyScans($user)) {
            return route('organizer.scanner-dashboard');
        }

        if ($user->organizations()->exists()) {
            return route('organizer.dashboard');
        }

        return route('home');
    }

    /**
     * Shared scanner logins, and people whose every membership is the Scanner role.
     */
    private static function onlyScans(User $user): bool
    {
        if ($user->isScannerAccount()) {
            return true;
        }

        $roles = $user->loadMissing('organizations')->organizations->map(fn ($organization) => $organization->pivot->role);

        return $roles->isNotEmpty() && $roles->every(fn (OrganizationRole $role) => $role === OrganizationRole::Scanner);
    }
}
