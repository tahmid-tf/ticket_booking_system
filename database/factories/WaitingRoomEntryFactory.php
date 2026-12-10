<?php

namespace Database\Factories;

use App\Models\Event;
use App\Models\WaitingRoomEntry;
use Illuminate\Database\Eloquent\Factories\Factory;
use Illuminate\Support\Str;

/**
 * @extends Factory<WaitingRoomEntry>
 */
class WaitingRoomEntryFactory extends Factory
{
    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'event_id' => Event::factory(),
            'token' => (string) Str::ulid(),
            'session_id' => Str::random(40),
            'joined_at' => now(),
        ];
    }
}
