<?php

namespace Database\Factories;

use App\Models\City;
use App\Models\Venue;
use Illuminate\Database\Eloquent\Factories\Factory;
use Illuminate\Support\Str;

/**
 * @extends Factory<Venue>
 */
class VenueFactory extends Factory
{
    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        $name = fake()->unique()->company().' Hall';

        return [
            'city_id' => City::factory(),
            'slug' => Str::slug($name),
            'name' => $name,
            'address' => fake()->streetAddress(),
            'capacity' => fake()->numberBetween(200, 5000),
        ];
    }
}
