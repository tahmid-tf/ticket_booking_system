<?php

namespace Database\Factories;

use App\Enums\KycStatus;
use App\Enums\OrganizationRole;
use App\Models\Organization;
use App\Models\PayoutAccount;
use App\Models\Plan;
use App\Models\Subscription;
use App\Models\User;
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
            'phone' => fake()->numerify('+88017########'),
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

    /**
     * Every onboarding step done: KYC submitted, payout account and an active plan.
     */
    public function onboarded(): static
    {
        return $this->state(fn () => ['kyc_submitted_at' => now()])
            ->afterCreating(function (Organization $organization) {
                PayoutAccount::factory()->for($organization)->create();
                Subscription::factory()->for($organization)->for(Plan::factory())->create();
            });
    }

    /**
     * Attach a member with the given role (creates a user when none is given).
     */
    public function withMember(OrganizationRole $role = OrganizationRole::Owner, ?User $user = null): static
    {
        return $this->afterCreating(function (Organization $organization) use ($role, $user) {
            $organization->members()->attach($user ?? User::factory()->create(), ['role' => $role]);
        });
    }
}
