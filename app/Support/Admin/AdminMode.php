<?php

namespace App\Support\Admin;

use App\Models\Organization;
use App\Models\User;
use App\Support\Audit\AuditTrail;
use Illuminate\Auth\Access\AuthorizationException;

/**
 * Let platform admins work in one organization with owner access while staying signed in as
 * themselves. Audit entries keep the admin's identity.
 */
class AdminMode
{
    public const SESSION_KEY = 'admin_organization_id';

    /** Platform roles that may run an organization. */
    public const ROLES = ['super_admin', 'admin'];

    /** @var array<int, bool> */
    private array $isAdmin = [];

    public function __construct(private Impersonation $impersonation) {}

    public function start(User $admin, Organization $organization): void
    {
        if (! $this->mayRun($admin) || $this->impersonation->isImpersonating()) {
            throw new AuthorizationException(__('Only platform admins can open an organization.'));
        }

        if (! $organization->hasCompletedOnboarding()) {
            throw new AuthorizationException(__('This organization has not finished setting up yet.'));
        }

        session()->put(self::SESSION_KEY, $organization->id);

        AuditTrail::record($organization, $admin, 'admin_mode_started', byAdmin: true);
    }

    public function stop(User $admin): void
    {
        $organization = $this->organization($admin);
        session()->forget(self::SESSION_KEY);

        if ($organization !== null) {
            AuditTrail::record($organization, $admin, 'admin_mode_ended', byAdmin: true);
        }
    }

    /**
     * The organization this signed-in admin is working in, if any.
     */
    public function organization(?User $user): ?Organization
    {
        $id = $this->organizationId($user);

        return $id === null ? null : Organization::find($id);
    }

    /**
     * Whether this user is an admin working inside this organization right now.
     */
    public function actsOn(User $user, Organization $organization): bool
    {
        return $this->organizationId($user) === $organization->id;
    }

    public function isActive(?User $user): bool
    {
        return $this->organizationId($user) !== null;
    }

    /**
     * Only apply the admin's selected organization to the signed-in user. Other user
     * records loaded during the same request keep their own access.
     */
    private function organizationId(?User $user): ?int
    {
        if ($user === null || ! app()->bound('session')) {
            return null;
        }

        $id = session()->get(self::SESSION_KEY);

        // Only the signed-in admin, never another user model looked up in the same request.
        if ($id === null || auth()->id() !== $user->id || ! $this->mayRun($user)) {
            return null;
        }

        return (int) $id;
    }

    private function mayRun(User $user): bool
    {
        return $this->isAdmin[$user->id] ??= $user->hasAnyRole(self::ROLES);
    }
}
