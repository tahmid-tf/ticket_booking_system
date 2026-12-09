<?php

namespace Database\Factories;

use App\Models\Plan;
use Illuminate\Database\Eloquent\Factories\Factory;
use Illuminate\Support\Str;

/**
 * @extends Factory<Plan>
 */
class PlanFactory extends Factory
{
    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        $name = Str::title(fake()->unique()->word());

        return [
            'slug' => Str::slug($name),
            'name' => $name,
            'monthly_price' => 0,
            'commission_bps' => 600,
            'per_ticket_fixed' => 1000,
            'payout_delay_days' => 5,
            'features' => [],
            'is_public' => true,
            'is_active' => true,
            'sort_order' => 0,
        ];
    }
}
