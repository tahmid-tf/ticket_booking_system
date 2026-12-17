<?php

namespace App\Support\Team;

use App\Enums\OrganizationRole;
use App\Models\Organization;
use App\Models\User;
use Illuminate\Support\Facades\DB;

/**
 * Manager logins an organizer creates by hand. Managers see everything except
 * money pages but change nothing; the organizer keeps their password on file,
 * like scanner logins, so it can be looked up and shared again.
 */
final class ManagerAccounts
{
    /**
     * @param  array{name: string, email: string, phone: ?string, password: string}  $details
     */
    public static function create(Organization $organization, array $details): User
    {
        return DB::transaction(function () use ($organization, $details) {
            $user = new User;
            $user->forceFill([
                'name' => trim($details['name']),
                'email' => $details['email'],
                'email_verified_at' => now(),
                'phone' => $details['phone'],
                'password' => $details['password'],
                'scanner_password' => $details['password'],
                'locale' => app()->getLocale(),
                'current_organization_id' => $organization->id,
                'managed_by_organization_id' => $organization->id,
            ])->save();

            // A new manager starts view only; an owner grants more on Manager access.
            $organization->members()->attach($user->id, ['role' => OrganizationRole::Manager, 'permissions' => []]);

            return $user;
        });
    }
}
