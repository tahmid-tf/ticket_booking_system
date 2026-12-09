<?php

namespace Database\Factories;

use App\Enums\TicketStatus;
use App\Models\Order;
use App\Models\OrderItem;
use App\Models\Ticket;
use App\Models\TicketType;
use Illuminate\Database\Eloquent\Factories\Factory;
use Illuminate\Support\Str;

/**
 * Builds a paid order with one item, then a signed ticket for it.
 *
 * @extends Factory<Ticket>
 */
class TicketFactory extends Factory
{
    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'order_item_id' => function () {
                $order = Order::factory()->paid()->create();
                $ticketType = TicketType::factory()->for($order->event)->create();

                return OrderItem::create([
                    'order_id' => $order->id,
                    'ticket_type_id' => $ticketType->id,
                    'quantity' => 1,
                    'unit_price' => $ticketType->price,
                    'total' => $ticketType->price,
                ])->id;
            },
            'order_id' => fn (array $attributes) => OrderItem::find($attributes['order_item_id'])->order_id,
            'ticket_type_id' => fn (array $attributes) => OrderItem::find($attributes['order_item_id'])->ticket_type_id,
            'event_id' => fn (array $attributes) => Order::find($attributes['order_id'])->event_id,
            'holder_name' => fake()->name(),
            'status' => TicketStatus::Valid,
        ];
    }

    public function configure(): static
    {
        return $this->afterMaking(function (Ticket $ticket) {
            $ticket->ulid ??= Str::ulid()->toBase32();
            $ticket->signature ??= Ticket::sign($ticket->ulid, $ticket->event->ticket_secret);
        });
    }
}
