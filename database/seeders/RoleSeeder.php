<?php

namespace Database\Seeders;

use App\Models\User;
use Illuminate\Database\Seeder;
use Spatie\Permission\Models\Role;
use Spatie\Permission\PermissionRegistrar;

/**
 * Seed platform staff roles. Each organization assigns its own owner, manager, finance and
 * scanner roles through team memberships.
 */
class RoleSeeder extends Seeder
{
    public function run(): void
    {
        app(PermissionRegistrar::class)->forgetCachedPermissions();

        foreach (User::ADMIN_ROLES as $role) {
            Role::findOrCreate($role, 'web');
        }
    }
}
