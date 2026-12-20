<?php

namespace App\Policies;

use App\Enums\ManagerPermission;
use App\Enums\OrganizationRole;
use App\Models\Organization;
use App\Models\User;

/**
 * Organization roles: owner (everything), manager (sees everything except
 * money pages and the team; changes only what an owner granted, see
 * ManagerPermission, plus custom entries and deletion requests), finance
 * (payouts and statements), scanner (gate entry only).
 */
class OrganizationPolicy
{
    /** Platform roles that review organizations and their KYC documents. */
    private const REVIEWER_ROLES = ['super_admin', 'admin', 'support'];

    /**
     * Staff who may look organizations up: reviewers, plus finance for balances and adjustments.
     */
    private const STAFF_VIEWER_ROLES = [...self::REVIEWER_ROLES, 'finance'];

    /**
     * Reserve the platform directory for staff. Team membership grants access to individual
     * organizations through view().
     */
    public function viewAny(User $user): bool
    {
        return $user->hasAnyRole(self::STAFF_VIEWER_ROLES);
    }

    public function view(User $user, Organization $organization): bool
    {
        return $user->belongsToOrganization($organization) || $user->hasAnyRole(self::STAFF_VIEWER_ROLES);
    }

    /**
     * Limit verification decisions to reviewers. Finance staff can look up organizations
     * without gaining access to review their documents.
     */
    public function reviewKyc(User $user, Organization $organization): bool
    {
        return $user->hasAnyRole(self::REVIEWER_ROLES);
    }

    public function update(User $user, Organization $organization): bool
    {
        return $user->hasOrganizationPermission($organization, ManagerPermission::OrganizationDetails);
    }

    /**
     * Creating, editing and publishing events, and their seat maps.
     */
    public function manageEvents(User $user, Organization $organization): bool
    {
        return $user->hasOrganizationPermission($organization, ManagerPermission::Events);
    }

    /**
     * Cancelling an event also asks for its money, so it takes both rights.
     */
    public function cancelEvents(User $user, Organization $organization): bool
    {
        return $this->manageEvents($user, $organization) && $this->managePayouts($user, $organization);
    }

    /**
     * Require both the platform refund setting and the organization's permission. Disabling
     * refunds leaves existing manager grants intact.
     */
    public function refundOrders(User $user, Organization $organization): bool
    {
        return config('features.refunds') && $user->hasOrganizationPermission($organization, ManagerPermission::Refunds);
    }

    /**
     * Deleting and restoring tickets, and answering deletion requests.
     */
    public function deleteTickets(User $user, Organization $organization): bool
    {
        return $user->hasOrganizationPermission($organization, ManagerPermission::DeleteTickets);
    }

    public function messageAttendees(User $user, Organization $organization): bool
    {
        return $user->hasOrganizationPermission($organization, ManagerPermission::MessageAttendees);
    }

    public function managePromoCodes(User $user, Organization $organization): bool
    {
        return $user->hasOrganizationPermission($organization, ManagerPermission::PromoCodes);
    }

    /**
     * Entry gates and scanner devices.
     */
    public function manageGates(User $user, Organization $organization): bool
    {
        return $user->hasOrganizationPermission($organization, ManagerPermission::Gates);
    }

    /**
     * Check permission to schedule gate staff separately from permission to scan tickets at
     * the gate.
     */
    public function assignScanners(User $user, Organization $organization): bool
    {
        return $user->hasOrganizationPermission($organization, ManagerPermission::ScannerAssignments);
    }

    /**
     * Seeing events, settings, scanner assignments and the rest without changing them.
     */
    public function viewOperations(User $user, Organization $organization): bool
    {
        return $user->hasOrganizationRole($organization, [OrganizationRole::Owner, OrganizationRole::Manager]);
    }

    /**
     * Owners and managers can record guests and cash sales without a separate permission to
     * edit the event.
     */
    public function addCustomEntries(User $user, Organization $organization): bool
    {
        return $user->hasOrganizationRole($organization, [OrganizationRole::Owner, OrganizationRole::Manager]);
    }

    /**
     * Managers who may not delete tickets themselves ask, and someone who may decides.
     */
    public function requestTicketDeletion(User $user, Organization $organization): bool
    {
        return $user->hasOrganizationRole($organization, [OrganizationRole::Manager])
            && ! $user->hasOrganizationPermission($organization, ManagerPermission::DeleteTickets);
    }

    /**
     * Sales figures, orders and attendee details: not for gate staff.
     */
    public function viewSales(User $user, Organization $organization): bool
    {
        return $user->hasOrganizationRole($organization, [OrganizationRole::Owner, OrganizationRole::Manager, OrganizationRole::Finance]);
    }

    /**
     * Reserve membership and permission changes for owners so managers cannot expand their
     * own access.
     */
    public function manageTeam(User $user, Organization $organization): bool
    {
        return $user->hasOrganizationRole($organization, [OrganizationRole::Owner]);
    }

    /**
     * Owners and finance members can manage payout destinations and requests. Access to
     * sales reports alone does not grant this permission.
     */
    public function managePayouts(User $user, Organization $organization): bool
    {
        return $user->hasOrganizationRole($organization, [OrganizationRole::Owner, OrganizationRole::Finance]);
    }

    public function manageBilling(User $user, Organization $organization): bool
    {
        return $user->hasOrganizationRole($organization, [OrganizationRole::Owner, OrganizationRole::Finance]);
    }

    /**
     * Opening check-in pages: everyone on the team. Who may actually scan is
     * decided per event by EventPolicy::scan and by useScanner.
     */
    public function scanTickets(User $user, Organization $organization): bool
    {
        return $user->belongsToOrganization($organization);
    }

    /**
     * Opening the scanner and registering a scanning device. Managers need the
     * Scan tickets permission; everyone else on the team may.
     */
    public function useScanner(User $user, Organization $organization): bool
    {
        return match ($user->roleIn($organization)) {
            null => false,
            OrganizationRole::Manager => $user->hasOrganizationPermission($organization, ManagerPermission::CheckIn),
            default => true,
        };
    }

    public function delete(User $user, Organization $organization): bool
    {
        return $user->hasOrganizationRole($organization, [OrganizationRole::Owner]);
    }
}
