<?php

namespace Database\Seeders;

use App\Models\User;
use Illuminate\Database\Console\Seeds\WithoutModelEvents;
use Illuminate\Database\Seeder;

class DatabaseSeeder extends Seeder
{
    use WithoutModelEvents;

    /**
     * Seed the application's database.
     */
    public function run(): void
    {
        $this->call(RoleSeeder::class);

        if (app()->isLocal()) {
            // Local-only admin; the factory's default password is "password".
            User::factory()
                ->create(['name' => 'Platform Admin', 'email' => 'admin@example.com'])
                ->assignRole('super_admin');
        }
    }
}
