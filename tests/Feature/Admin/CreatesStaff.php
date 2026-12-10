<?php

namespace Tests\Feature\Admin;

use App\Models\User;
use Spatie\Permission\Models\Role;

trait CreatesStaff
{
    /**
     * A staff member with two-factor authentication on, signed in.
     */
    protected function signInAsStaff(string $role): User
    {
        $user = User::factory()->withTwoFactor()->create();
        $user->assignRole(Role::findOrCreate($role));
        $this->actingAs($user);

        return $user;
    }
}
