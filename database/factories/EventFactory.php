<?php

namespace Database\Factories;

use App\Enums\EventStatus;
use App\Enums\EventVisibility;
use App\Enums\FeeMode;
use App\Models\Category;
use App\Models\City;
use App\Models\Event;
use App\Models\Organization;
use App\Models\Plan;
use Illuminate\Database\Eloquent\Factories\Factory;
use Illuminate\Support\Str;

/**
 * @extends Factory<Event>
 */
class EventFactory extends Factory
{
    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        $title = Str::title(fake()->unique()->words(3, true));
        $startsAt = fake()->dateTimeBetween('+3 days', '+60 days');

        return [
            'organization_id' => Organization::factory(),
            'category_id' => Category::factory(),
            'city_id' => City::factory(),
            'plan_id' => Plan::factory(),
            'slug' => Str::slug($title).'-'.Str::lower(Str::random(5)),
            'title' => $title,
            'summary' => fake()->sentence(),
            'description' => fake()->paragraphs(3, true),
            'status' => EventStatus::Draft,
            'visibility' => EventVisibility::Public,
            'starts_at' => $startsAt,
            'ends_at' => (clone $startsAt)->modify('+4 hours'),
            'fee_mode' => FeeMode::PassOn,
        ];
    }

    public function published(): static
    {
        return $this->state(fn () => [
            'status' => EventStatus::Published,
            'published_at' => now(),
        ]);
    }

    public function past(): static
    {
        return $this->state(fn () => [
            'status' => EventStatus::Ended,
            'starts_at' => now()->subDays(10),
            'ends_at' => now()->subDays(10)->addHours(4),
        ]);
    }
}
