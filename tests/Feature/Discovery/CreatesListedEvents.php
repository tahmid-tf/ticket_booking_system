<?php

namespace Tests\Feature\Discovery;

use App\Models\Event;
use App\Models\Order;
use App\Models\OrderItem;
use App\Models\Organization;
use App\Models\Ticket;
use App\Models\TicketType;
use Carbon\CarbonInterface;

trait CreatesListedEvents
{
    /**
     * A published, public, upcoming event by a verified organizer with one ticket type.
     *
     * @param  array<string, mixed>  $attributes
     */
    protected function listedEvent(array $attributes = [], int $price = 50000): Event
    {
        $event = Event::factory()->published()->for(Organization::factory()->verified())->create($attributes);
        TicketType::factory()->for($event)->create(['price' => $price]);

        return $event;
    }

    protected function sellTickets(Event $event, int $count, CarbonInterface $at): void
    {
        $order = Order::factory()->paid()->for($event)->create();
        $ticketType = $event->ticketTypes()->first();
        $item = OrderItem::create(['order_id' => $order->id, 'ticket_type_id' => $ticketType->id, 'quantity' => $count, 'unit_price' => $ticketType->price, 'total' => $ticketType->price * $count]);

        Ticket::factory()->count($count)->create([
            'order_item_id' => $item->id,
            'order_id' => $order->id,
            'ticket_type_id' => $ticketType->id,
            'event_id' => $event->id,
            'created_at' => $at,
        ]);
    }
}
