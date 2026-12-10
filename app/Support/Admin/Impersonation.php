<?php

namespace App\Support\Admin;

use App\Models\User;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Support\Facades\Auth;

/**
 * Lets platform admins see the app as an organizer to help them. The admin's
 * ID stays in the session so they can switch back; every switch is logged.
 */
class Impersonation
{
    public const SESSION_KEY = 'impersonator_id';

    public function start(User $admin, User $target): void
    {
        if (! $this->canImpersonate($admin, $target)) {
            throw new AuthorizationException(__('You cannot sign in as this user.'));
        }

        activity('admin')->causedBy($admin)->performedOn($target)->log('impersonation_started');

        Auth::login($target);
        session()->put(self::SESSION_KEY, $admin->id);
    }

    /**
     * Switch back to the admin. Returns the admin, or null if nobody was impersonating.
     */
    public function stop(): ?User
    {
        $admin = $this->impersonator();
        $target = Auth::user();

        if ($admin === null) {
            return null;
        }

        session()->forget(self::SESSION_KEY);
        Auth::login($admin);

        activity('admin')->causedBy($admin)->performedOn($target)->log('impersonation_ended');

        return $admin;
    }

    public function isImpersonating(): bool
    {
        return session()->has(self::SESSION_KEY);
    }

    public function impersonator(): ?User
    {
        $id = session()->get(self::SESSION_KEY);

        return $id ? User::find($id) : null;
    }

    /**
     * Super admins and admins may sign in as customers and organizers, never as staff.
     */
    public function canImpersonate(User $admin, User $target): bool
    {
        return $admin->hasAnyRole(['super_admin', 'admin'])
            && ! $target->hasAnyRole(User::ADMIN_ROLES)
            && ! $admin->is($target)
            && ! $this->isImpersonating();
    }
}
