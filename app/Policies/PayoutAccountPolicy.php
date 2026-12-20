<?php

namespace App\Policies;

use App\Models\PayoutAccount;
use App\Models\User;

/**
 * Use the account's own organization to check payout permissions, even when the user
 * belongs to several teams.
 */
class PayoutAccountPolicy
{
    public function view(User $user, PayoutAccount $account): bool
    {
        return $user->can('managePayouts', $account->organization);
    }

    public function update(User $user, PayoutAccount $account): bool
    {
        return $user->can('managePayouts', $account->organization);
    }

    public function delete(User $user, PayoutAccount $account): bool
    {
        return $user->can('managePayouts', $account->organization);
    }
}
