<?php

namespace Database\Seeders;

use App\Models\User;
use Illuminate\Database\Seeder;

class DatabaseSeeder extends Seeder
{
    /**
     * Seed the application's database. Model events stay on: models
     * generate ULIDs, ticket secrets and order references while creating.
     */
    public function run(): void
    {
        $this->call([
            RoleSeeder::class,
            ReferenceDataSeeder::class,
            BillingSeeder::class,
            LegalPagesSeeder::class,
        ]);

        if (app()->isLocal()) {
            // Local-only admin; the factory's default password is "password".
            User::factory()
                ->create(['name' => 'Platform Admin', 'email' => 'admin@example.com'])
                ->assignRole('super_admin');

            $this->call(DemoSeeder::class);
        }
    }
}
