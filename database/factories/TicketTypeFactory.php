<?php

namespace Database\Factories;

use App\Models\Event;
use App\Models\TicketType;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<TicketType>
 */
class TicketTypeFactory extends Factory
{
    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'event_id' => Event::factory(),
            'name' => fake()->randomElement(['General', 'VIP', 'Early Bird', 'Student']),
            'price' => fake()->randomElement([500, 800, 1500, 2500]) * 100,
            'quantity' => 200,
        ];
    }

    public function free(): static
    {
        return $this->state(fn () => ['name' => 'Free', 'price' => 0]);
    }
}
