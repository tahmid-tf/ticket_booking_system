<?php

namespace Database\Factories;

use App\Enums\OrderStatus;
use App\Enums\PaymentGateway;
use App\Models\Event;
use App\Models\Order;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<Order>
 */
class OrderFactory extends Factory
{
    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'event_id' => Event::factory()->published(),
            'organization_id' => fn (array $attributes) => Event::find($attributes['event_id'])->organization_id,
            'buyer_name' => fake()->name(),
            'buyer_email' => fake()->safeEmail(),
            'buyer_phone' => fake()->numerify('+8801#########'),
            'status' => OrderStatus::Pending,
            'subtotal' => 100_000,
            'platform_fee' => 7_000,
            'gateway_fee' => 1_500,
            'vat' => 1_050,
            'total' => 109_550,
            'organizer_net' => 100_000,
            'fee_snapshot' => ['commission_bps' => 600, 'per_ticket_fixed' => 1000],
            'gateway' => PaymentGateway::Bkash,
        ];
    }

    public function paid(): static
    {
        return $this->state(fn () => [
            'status' => OrderStatus::Paid,
            'paid_at' => now(),
        ]);
    }
}
