<?php

namespace Tests\Feature\Tickets;

use App\Enums\OrderStatus;
use App\Enums\TicketStatus;
use App\Models\Event;
use App\Models\Order;
use App\Models\OrderItem;
use App\Models\Organization;
use App\Models\SmsLog;
use App\Models\Ticket;
use App\Models\TicketType;

trait IssuesTickets
{
    /**
     * A paid order with tickets held by the buyer, without going through checkout.
     *
     * @param  array<string, mixed>  $eventAttributes
     */
    protected function paidOrder(int $quantity = 1, array $eventAttributes = [], string $phone = '+8801712345678'): Order
    {
        $event = Event::factory()->published()->for(Organization::factory()->verified())->create($eventAttributes);
        $ticketType = TicketType::factory()->for($event)->create(['price' => 50_000, 'quantity_sold' => $quantity]);
        $order = Order::factory()->for($event)->create([
            'status' => OrderStatus::Paid,
            'paid_at' => now(),
            'buyer_name' => 'Rahim Uddin',
            'buyer_phone' => $phone,
            'buyer_email' => 'rahim@example.com',
            'locale' => 'en',
        ]);
        $item = OrderItem::create(['order_id' => $order->id, 'ticket_type_id' => $ticketType->id, 'quantity' => $quantity, 'unit_price' => 50_000, 'total' => 50_000 * $quantity]);

        foreach (range(1, $quantity) as $position) {
            $ulid = (new Ticket)->newUniqueId();
            Ticket::create([
                'ulid' => $ulid,
                'order_id' => $order->id,
                'order_item_id' => $item->id,
                'event_id' => $event->id,
                'ticket_type_id' => $ticketType->id,
                'holder_name' => 'Rahim Uddin',
                'holder_phone' => $phone,
                'holder_email' => 'rahim@example.com',
                'status' => TicketStatus::Valid,
                'signature' => Ticket::sign($ulid, $event->ticket_secret),
            ]);
        }

        return $order->fresh();
    }

    /**
     * Prove a phone in this test session the way a buyer would: OTP on My Tickets.
     */
    protected function provePhone(string $phone = '01712345678'): void
    {
        $this->post(route('tickets.find.send'), ['phone' => $phone])->assertSessionHasNoErrors();
        preg_match('/\b(\d{6})\b/', SmsLog::latest('id')->value('message'), $matches);
        $this->post(route('tickets.find.verify'), ['code' => $matches[1]])->assertSessionHasNoErrors();
    }
}
