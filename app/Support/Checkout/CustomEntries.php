<?php

namespace App\Support\Checkout;

use App\Enums\OrderStatus;
use App\Enums\PaymentGateway;
use App\Models\Event;
use App\Models\Order;
use App\Models\OrderItem;
use App\Models\TicketType;
use App\Models\User;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/**
 * Issue tickets for guests or cash sales through the normal delivery process. Each person
 * gets a zero-value order, so these tickets do not increase the organizer's payout.
 */
class CustomEntries
{
    public const MAX_PER_BATCH = 50;

    public function __construct(private OrderFulfiller $fulfiller) {}

    /**
     * All entries are added, or none when any ticket type has too few left.
     *
     * @param  list<array{ticket_type_id: int, name: string, phone: string, email: ?string}>  $entries
     * @return Collection<int, Order>
     *
     * @throws CheckoutException
     */
    public function add(Event $event, array $entries, User $enteredBy, ?string $remarks): Collection
    {
        return DB::transaction(function () use ($event, $entries, $enteredBy, $remarks) {
            $this->assertStock($event, $entries);

            return collect($entries)->map(function (array $entry) use ($event, $enteredBy, $remarks) {
                $order = Order::create([
                    'event_id' => $event->id,
                    'organization_id' => $event->organization_id,
                    'entered_by_id' => $enteredBy->id,
                    'entered_at' => now(),
                    'remarks' => $remarks,
                    'buyer_name' => $entry['name'],
                    'buyer_phone' => $entry['phone'],
                    'buyer_email' => $entry['email'] ?? null,
                    'status' => OrderStatus::Pending,
                    'gateway' => PaymentGateway::Free,
                    'subtotal' => 0,
                    'total' => 0,
                    'organizer_net' => 0,
                    'fee_snapshot' => [],
                    'locale' => app()->getLocale(),
                ]);

                OrderItem::create(['order_id' => $order->id, 'ticket_type_id' => $entry['ticket_type_id'], 'quantity' => 1, 'unit_price' => 0, 'total' => 0]);

                if (! $this->fulfiller->fulfil($order)) {
                    throw new CheckoutException(__('Tickets ran out while adding these entries. Nothing was added.'));
                }

                return $order;
            });
        });
    }

    /**
     * Group guests by ticket type before checking stock. Lock the requested general
     * admission types together so the whole group can be accepted or rejected.
     *
     * @param  list<array{ticket_type_id: int}>  $entries
     *
     * @throws CheckoutException
     */
    private function assertStock(Event $event, array $entries): void
    {
        $wanted = collect($entries)->countBy('ticket_type_id');
        $types = TicketType::where('event_id', $event->id)->where('is_seated', false)->whereKey($wanted->keys())->orderBy('id')->lockForUpdate()->get()->keyBy('id');

        foreach ($wanted as $ticketTypeId => $count) {
            $type = $types->get($ticketTypeId) ?? throw new CheckoutException(__('One of the ticket types is not available for custom entries.'));

            if ($count > $type->remaining()) {
                throw new CheckoutException(__('Only :count :name tickets are left.', ['count' => $type->remaining(), 'name' => $type->name]));
            }
        }
    }
}
