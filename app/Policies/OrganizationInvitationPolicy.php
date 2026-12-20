<?php

namespace App\Policies;

use App\Models\OrganizationInvitation;
use App\Models\User;

/**
 * Check permission to manage the team that issued the invitation before allowing someone
 * to revoke it.
 */
class OrganizationInvitationPolicy
{
    public function delete(User $user, OrganizationInvitation $invitation): bool
    {
        return $user->can('manageTeam', $invitation->organization);
    }
}
