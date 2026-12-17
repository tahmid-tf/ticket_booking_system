<?php

namespace App\Policies;

use App\Enums\OrganizationRole;
use App\Models\Organization;
use App\Models\User;

/**
 * Organization roles: owner (everything), manager (sees everything except
 * money pages but changes nothing, apart from adding custom entries and asking
 * for tickets to be deleted), finance (payouts and statements), scanner (gate
 * entry only).
 */
class OrganizationPolicy
{
    /** Platform roles that review organizations and their KYC documents. */
    private const REVIEWER_ROLES = ['super_admin', 'admin', 'support'];

    /**
     * Staff who may look organizations up: reviewers, plus finance for balances and adjustments.
     */
    private const STAFF_VIEWER_ROLES = [...self::REVIEWER_ROLES, 'finance'];

    public function viewAny(User $user): bool
    {
        return $user->hasAnyRole(self::STAFF_VIEWER_ROLES);
    }

    public function view(User $user, Organization $organization): bool
    {
        return $user->belongsToOrganization($organization) || $user->hasAnyRole(self::STAFF_VIEWER_ROLES);
    }

    public function reviewKyc(User $user, Organization $organization): bool
    {
        return $user->hasAnyRole(self::REVIEWER_ROLES);
    }

    public function update(User $user, Organization $organization): bool
    {
        return $user->hasOrganizationRole($organization, [OrganizationRole::Owner]);
    }

    public function manageEvents(User $user, Organization $organization): bool
    {
        return $user->hasOrganizationRole($organization, [OrganizationRole::Owner]);
    }

    /**
     * Seeing events, settings, scanner assignments and the rest without changing them.
     */
    public function viewOperations(User $user, Organization $organization): bool
    {
        return $user->hasOrganizationRole($organization, [OrganizationRole::Owner, OrganizationRole::Manager]);
    }

    public function addCustomEntries(User $user, Organization $organization): bool
    {
        return $user->hasOrganizationRole($organization, [OrganizationRole::Owner, OrganizationRole::Manager]);
    }

    /**
     * Managers cannot delete tickets themselves: they ask, and an owner decides.
     */
    public function requestTicketDeletion(User $user, Organization $organization): bool
    {
        return $user->hasOrganizationRole($organization, [OrganizationRole::Manager]);
    }

    /**
     * Sales figures, orders and attendee details: not for gate staff.
     */
    public function viewSales(User $user, Organization $organization): bool
    {
        return $user->hasOrganizationRole($organization, [OrganizationRole::Owner, OrganizationRole::Manager, OrganizationRole::Finance]);
    }

    public function manageTeam(User $user, Organization $organization): bool
    {
        return $user->hasOrganizationRole($organization, [OrganizationRole::Owner]);
    }

    public function managePayouts(User $user, Organization $organization): bool
    {
        return $user->hasOrganizationRole($organization, [OrganizationRole::Owner, OrganizationRole::Finance]);
    }

    public function manageBilling(User $user, Organization $organization): bool
    {
        return $user->hasOrganizationRole($organization, [OrganizationRole::Owner, OrganizationRole::Finance]);
    }

    public function scanTickets(User $user, Organization $organization): bool
    {
        return $user->belongsToOrganization($organization);
    }

    public function delete(User $user, Organization $organization): bool
    {
        return $user->hasOrganizationRole($organization, [OrganizationRole::Owner]);
    }
}
