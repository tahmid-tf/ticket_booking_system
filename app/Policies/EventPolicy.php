<?php

namespace App\Policies;

use App\Models\Event;
use App\Models\User;

/**
 * Owners and managers run events; any reviewer role may see them.
 */
class EventPolicy
{
    public function view(User $user, Event $event): bool
    {
        return $user->belongsToOrganization($event->organization) || $user->hasAnyRole(['admin', 'support']);
    }

    public function update(User $user, Event $event): bool
    {
        return $user->can('manageEvents', $event->organization);
    }

    public function delete(User $user, Event $event): bool
    {
        return $event->isDraft() && ! $event->hasSales() && $user->can('manageEvents', $event->organization);
    }

    public function review(User $user, Event $event): bool
    {
        return $user->hasAnyRole(['admin', 'support']);
    }
}
