<?php

namespace Database\Seeders;

use App\Models\User;
use Illuminate\Database\Seeder;
use Spatie\Permission\Models\Role;
use Spatie\Permission\PermissionRegistrar;

/**
 * Platform staff roles. Organization roles (owner, manager, finance, scanner)
 * are scoped per organization and arrive in Phase 3.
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
