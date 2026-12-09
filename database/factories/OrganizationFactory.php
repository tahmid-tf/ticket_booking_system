<?php

namespace Database\Factories;

use App\Enums\KycStatus;
use App\Models\Organization;
use Illuminate\Database\Eloquent\Factories\Factory;
use Illuminate\Support\Str;

/**
 * @extends Factory<Organization>
 */
class OrganizationFactory extends Factory
{
    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        $name = fake()->unique()->company();

        return [
            'slug' => Str::slug($name).'-'.Str::lower(Str::random(4)),
            'name' => $name,
            'legal_name' => $name.' Ltd.',
            'bio' => fake()->sentence(12),
            'email' => fake()->companyEmail(),
            'phone' => fake()->numerify('+8801#########'),
            'kyc_status' => KycStatus::Pending,
        ];
    }

    public function verified(): static
    {
        return $this->state(fn () => [
            'kyc_status' => KycStatus::Verified,
            'trade_licence' => fake()->numerify('TRAD/DNCC/######/2026'),
            'tin' => fake()->numerify('############'),
            'verified_at' => now(),
        ]);
    }
}
