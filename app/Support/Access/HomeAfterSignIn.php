<?php

namespace App\Support\Access;

use App\Models\User;

/**
 * Where someone lands after signing in: admins go to the admin panel,
 * organizers to their dashboard, everyone else to the home page.
 */
final class HomeAfterSignIn
{
    public static function url(User $user): string
    {
        if ($user->hasAnyRole(User::ADMIN_ROLES)) {
            return route('filament.admin.pages.dashboard');
        }

        if ($user->organizations()->exists()) {
            return route('organizer.dashboard');
        }

        return route('home');
    }
}
