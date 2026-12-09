<?php

namespace Database\Factories;

use App\Models\City;
use Illuminate\Database\Eloquent\Factories\Factory;
use Illuminate\Support\Str;

/**
 * @extends Factory<City>
 */
class CityFactory extends Factory
{
    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        $name = fake()->unique()->city();

        return [
            'slug' => Str::slug($name),
            'name' => $name,
            'division' => 'Dhaka',
            'latitude' => fake()->latitude(20.7, 26.6),
            'longitude' => fake()->longitude(88.0, 92.7),
            'sort_order' => 0,
            'is_active' => true,
        ];
    }
}
