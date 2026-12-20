<?php

namespace App\Policies;

use App\Models\Event;
use App\Models\User;

/**
 * Owners and managers run events; any reviewer role may see them.
 */
class EventPolicy
{
    /**
     * Allow members to view their organization's events and let platform reviewers inspect
     * submissions across organizations.
     */
    public function view(User $user, Event $event): bool
    {
        return $user->belongsToOrganization($event->organization) || $user->hasAnyRole(['admin', 'support']);
    }

    public function update(User $user, Event $event): bool
    {
        return $user->can('manageEvents', $event->organization);
    }

    /**
     * Event editors can remove only unsold drafts. Check for sales separately because draft
     * status alone does not establish that no tickets were sold.
     */
    public function delete(User $user, Event $event): bool
    {
        return $event->isDraft() && ! $event->hasSales() && $user->can('manageEvents', $event->organization);
    }

    /**
     * Check tickets in at this event's gate: scanner staff only where assigned.
     */
    public function scan(User $user, Event $event): bool
    {
        return $user->canScanAt($event);
    }

    /**
     * Keep moderation separate from event editing. Publishing decisions for submitted
     * events require a platform reviewer role.
     */
    public function review(User $user, Event $event): bool
    {
        return $user->hasAnyRole(['admin', 'support']);
    }
}
