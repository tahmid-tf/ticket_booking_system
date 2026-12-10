<?php

namespace App\Support\Admin;

use App\Models\User;
use Illuminate\Validation\ValidationException;
use Spatie\Permission\Models\Role;

/**
 * Grants and revokes platform staff roles. Organization roles are separate and untouched.
 */
class StaffRoles
{
    /**
     * @return array<string, string>
     */
    public static function options(): array
    {
        return [
            'super_admin' => __('Super admin: everything, including staff'),
            'admin' => __('Admin: everything except staff'),
            'support' => __('Support: organizers, events, content and logs'),
            'finance' => __('Finance: orders, refunds, settlements and payouts'),
        ];
    }

    /**
     * Replace the target's staff roles. An empty list removes them from staff.
     *
     * @param  list<string>  $roles
     */
    public function sync(User $actor, User $target, array $roles): void
    {
        $roles = array_values(array_intersect($roles, User::ADMIN_ROLES));

        if ($actor->is($target) && $actor->hasRole('super_admin') && ! in_array('super_admin', $roles, true)) {
            throw ValidationException::withMessages(['roles' => __('You cannot remove your own super admin role.')]);
        }

        $before = $target->getRoleNames()->intersect(User::ADMIN_ROLES)->values()->all();

        foreach (User::ADMIN_ROLES as $role) {
            Role::findOrCreate($role);
        }

        foreach (array_diff($before, $roles) as $role) {
            $target->removeRole($role);
        }

        foreach (array_diff($roles, $before) as $role) {
            $target->assignRole($role);
        }

        activity('admin')->causedBy($actor)->performedOn($target)
            ->withProperties(['before' => $before, 'after' => $roles])
            ->log('staff_roles_changed');
    }
}
