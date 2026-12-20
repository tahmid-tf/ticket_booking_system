<?php

namespace App\Support\Checkout;

use App\Enums\OrderStatus;
use App\Enums\TicketStatus;
use App\Events\SeatsChanged;
use App\Models\Event;
use App\Models\InventoryHold;
use App\Models\Order;
use App\Models\OrderItem;
use App\Models\Seat;
use App\Models\Ticket;
use App\Models\TicketType;
use App\Models\User;
use Illuminate\Database\QueryException;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/**
 * Reserve tickets during checkout. Lock each ticket type while checking general admission
 * stock. Unique indexes prevent two active holds or two live tickets for the same seat at an
 * event.
 */
class Inventory
{
    public const HOLD_MINUTES = 10;

    /** Extra time while the buyer is on the gateway's payment page. */
    public const PAYMENT_MINUTES = 15;

    public const MAX_SEATS_PER_ORDER = 10;

    /**
     * Hold tickets and open a pending order for them. Any earlier pending order
     * from the same checkout session for this event is released first.
     *
     * @param  array<int, int>  $quantities  ticket type id => quantity (general admission)
     * @param  list<int>  $seatIds  seats picked on the map (seated events)
     */
    public function reserve(Event $event, array $quantities, array $seatIds, string $sessionId, ?User $user): Order
    {
        $quantities = array_filter(array_map('intval', $quantities), fn (int $quantity) => $quantity > 0);
        $seatIds = array_values(array_unique(array_map('intval', $seatIds)));

        if ($quantities === [] && $seatIds === []) {
            throw new CheckoutException(__('Choose at least one ticket.'));
        }

        if (! $event->isOnSale()) {
            throw new CheckoutException(__('Tickets for this event are not on sale.'));
        }

        $this->releaseExpired($event);
        $this->releaseSessionOrders($event, $sessionId);

        return DB::transaction(function () use ($event, $quantities, $seatIds, $sessionId, $user) {
            $expiresAt = now()->addMinutes(self::HOLD_MINUTES);

            $order = Order::create([
                'event_id' => $event->id,
                'organization_id' => $event->organization_id,
                'user_id' => $user?->id,
                'buyer_name' => $user?->name,
                'buyer_email' => $user?->email,
                'buyer_phone' => $user?->phone,
                'status' => OrderStatus::Pending,
                'subtotal' => 0,
                'total' => 0,
                'organizer_net' => 0,
                'fee_snapshot' => [],
                'locale' => app()->getLocale(),
                'ip_address' => request()->ip(),
                'expires_at' => $expiresAt,
            ]);

            $hold = ['event_id' => $event->id, 'order_id' => $order->id, 'user_id' => $user?->id, 'session_id' => $sessionId, 'expires_at' => $expiresAt];

            if ($quantities !== []) {
                $this->holdGeneralAdmission($event, $order, $quantities, $hold);
            }

            if ($seatIds !== []) {
                $this->holdSeats($event, $order, $seatIds, $hold);
                SeatsChanged::for($event);
            }

            return $order;
        });
    }

    /**
     * Give a pending order's stock back.
     */
    public function release(Order $order, OrderStatus $status = OrderStatus::Cancelled, ?string $reason = null): void
    {
        DB::transaction(function () use ($order, $status, $reason) {
            $order = Order::whereKey($order->id)->lockForUpdate()->first();

            if ($order === null || ! $order->isPending()) {
                return;
            }

            $this->returnHeldStock($order);
            $order->update(['status' => $status, 'failure_reason' => $reason]);
        });
    }

    /**
     * Release every pending order whose hold has run out (optionally for one event).
     */
    public function releaseExpired(?Event $event = null): int
    {
        $released = 0;

        Order::where('status', OrderStatus::Pending)->where('expires_at', '<=', now())
            ->when($event, fn ($query) => $query->where('event_id', $event->id))
            ->orderBy('id')
            ->each(function (Order $order) use (&$released) {
                $this->release($order, OrderStatus::Cancelled, 'hold_expired');
                $released++;
            });

        return $released;
    }

    /**
     * Keep the holds while the buyer pays on the gateway's page.
     */
    public function extendForPayment(Order $order): void
    {
        $until = now()->addMinutes(self::PAYMENT_MINUTES);

        if ($order->expires_at === null || $order->expires_at->lt($until)) {
            $order->update(['expires_at' => $until]);
            $order->holds()->update(['expires_at' => $until]);
        }
    }

    /**
     * Turn a paid order's holds into sold stock. Call inside the payment transaction
     * with the order row locked.
     *
     * Returns false when the holds were already released (the buyer paid after the
     * hold expired) and the stock could not be taken again.
     */
    public function convertToSale(Order $order): bool
    {
        $holds = $order->holds()->get();

        if ($holds->isEmpty() && ! $this->retake($order)) {
            return false;
        }

        foreach ($order->items()->get()->groupBy('ticket_type_id') as $ticketTypeId => $items) {
            $quantity = (int) $items->sum('quantity');

            TicketType::whereKey($ticketTypeId)->update([
                'quantity_held' => DB::raw('GREATEST(CAST(quantity_held AS SIGNED) - '.$quantity.', 0)'),
                'quantity_sold' => DB::raw('quantity_sold + '.$quantity),
            ]);
        }

        $order->holds()->delete();

        return true;
    }

    /**
     * Put stock back on sale after tickets are voided by a refund.
     *
     * @param  Collection<int, Ticket>  $tickets
     */
    public function restock(Collection $tickets): void
    {
        foreach ($tickets->groupBy('ticket_type_id') as $ticketTypeId => $group) {
            TicketType::whereKey($ticketTypeId)->update([
                'quantity_sold' => DB::raw('GREATEST(CAST(quantity_sold AS SIGNED) - '.$group->count().', 0)'),
            ]);
        }

        $freedSeatEvents = $tickets->whereNotNull('seat_id')->pluck('event_id')->unique();

        Event::whereKey($freedSeatEvents)->pluck('ulid')->each(fn (string $ulid) => SeatsChanged::dispatch($ulid));
    }

    /**
     * Seat ids that cannot be picked right now: blocked, held by someone or sold.
     *
     * @return list<int>
     */
    public function unavailableSeatIds(Event $event): array
    {
        if ($event->seat_map_id === null) {
            return [];
        }

        $blocked = Seat::where('seat_map_id', $event->seat_map_id)->where('is_blocked', true)->pluck('id');
        $held = InventoryHold::where('event_id', $event->id)->whereNotNull('seat_id')->where('expires_at', '>', now())->pluck('seat_id');
        $sold = Ticket::where('event_id', $event->id)->whereNotNull('seat_id')->whereIn('status', [TicketStatus::Valid, TicketStatus::Used])->pluck('seat_id');

        return $blocked->merge($held)->merge($sold)->unique()->map(fn ($id) => (int) $id)->values()->all();
    }

    /**
     * Lock ticket types in ID order before checking remaining quantities. Keep the stock
     * check and hold creation in the same reservation transaction.
     *
     * @param  array<int, int>  $quantities
     * @param  array<string, mixed>  $hold
     */
    private function holdGeneralAdmission(Event $event, Order $order, array $quantities, array $hold): void
    {
        $types = TicketType::where('event_id', $event->id)->whereKey(array_keys($quantities))
            ->where('is_seated', false)->where('is_hidden', false)
            ->orderBy('id')->lockForUpdate()->get()->keyBy('id');

        foreach ($quantities as $ticketTypeId => $quantity) {
            $type = $types->get($ticketTypeId) ?? throw new CheckoutException(__('One of the tickets you chose is no longer available.'));

            $this->assertTypeOnSale($type);

            if ($quantity < $type->min_per_order || $quantity > $type->max_per_order) {
                throw new CheckoutException(__('You can buy :min to :max :name tickets per order.', ['min' => $type->min_per_order, 'max' => $type->max_per_order, 'name' => $type->name]));
            }

            if ($quantity > $type->remaining()) {
                throw new CheckoutException($type->remaining() === 0
                    ? __(':name is sold out.', ['name' => $type->name])
                    : __('Only :count :name tickets are left.', ['count' => $type->remaining(), 'name' => $type->name]));
            }

            $type->increment('quantity_held', $quantity);
            InventoryHold::create($hold + ['ticket_type_id' => $type->id, 'quantity' => $quantity]);
            OrderItem::create(['order_id' => $order->id, 'ticket_type_id' => $type->id, 'quantity' => $quantity, 'unit_price' => $type->price, 'total' => $type->price * $quantity]);
        }
    }

    /**
     * Match seats to ticket types by price zone. Check capacity for the whole zone
     * selection, then create a separate hold and order item for each seat.
     *
     * @param  list<int>  $seatIds
     * @param  array<string, mixed>  $hold
     */
    private function holdSeats(Event $event, Order $order, array $seatIds, array $hold): void
    {
        if (count($seatIds) > self::MAX_SEATS_PER_ORDER) {
            throw new CheckoutException(__('You can pick up to :count seats per order.', ['count' => self::MAX_SEATS_PER_ORDER]));
        }

        $seats = Seat::where('seat_map_id', $event->seat_map_id)->whereKey($seatIds)->get();

        if ($event->seat_map_id === null || $seats->count() !== count($seatIds) || $seats->contains('is_blocked', true)) {
            throw new CheckoutException(__('One of the seats you picked is not available.'));
        }

        $types = TicketType::where('event_id', $event->id)->where('is_seated', true)->where('is_hidden', false)
            ->orderBy('id')->lockForUpdate()->get()->keyBy('price_zone');

        if (array_intersect($seatIds, $this->unavailableSeatIds($event)) !== []) {
            throw new CheckoutException(__('Someone else just took one of your seats. Please pick again.'));
        }

        foreach ($seats->groupBy('price_zone') as $zone => $zoneSeats) {
            $type = $types->get($zone) ?? throw new CheckoutException(__('One of the seats you picked is not available.'));
            $this->assertTypeOnSale($type);

            if ($zoneSeats->count() > $type->remaining()) {
                throw new CheckoutException(__(':name is sold out.', ['name' => $type->name]));
            }

            $type->increment('quantity_held', $zoneSeats->count());

            foreach ($zoneSeats as $seat) {
                try {
                    InventoryHold::create($hold + ['ticket_type_id' => $type->id, 'seat_id' => $seat->id, 'quantity' => 1]);
                } catch (QueryException $exception) {
                    // holds_one_per_seat: another buyer holds this seat (an expired hold not yet swept also counts).
                    throw new CheckoutException(__('Someone else just took one of your seats. Please pick again.'), previous: $exception);
                }

                OrderItem::create(['order_id' => $order->id, 'ticket_type_id' => $type->id, 'seat_id' => $seat->id, 'quantity' => 1, 'unit_price' => $type->price, 'total' => $type->price]);
            }
        }
    }

    private function assertTypeOnSale(TicketType $type): void
    {
        $started = $type->sales_start_at === null || $type->sales_start_at->isPast();
        $open = $type->sales_end_at === null || $type->sales_end_at->isFuture();

        if (! $started || ! $open) {
            throw new CheckoutException(__(':name is not on sale right now.', ['name' => $type->name]));
        }
    }

    /**
     * The order lost its holds (expired). Take the same stock again if it is still free.
     *
     * Check every ticket type before creating any holds. Returning false lets
     * PaymentProcessor commit the payment and arrange a refund, so any partial
     * holds created before that return would also be committed.
     */
    private function retake(Order $order): bool
    {
        $items = $order->items()->get();
        $types = TicketType::whereKey($items->pluck('ticket_type_id')->unique())->orderBy('id')->lockForUpdate()->get()->keyBy('id');
        $takenSeats = $this->unavailableSeatIds($order->event);

        foreach ($items->groupBy('ticket_type_id') as $ticketTypeId => $group) {
            $type = $types->get($ticketTypeId);

            if ($type === null || $type->remaining() < $group->sum('quantity') || $group->pluck('seat_id')->filter()->intersect($takenSeats)->isNotEmpty()) {
                return false;
            }
        }

        foreach ($items->groupBy('ticket_type_id') as $ticketTypeId => $group) {
            $types->get($ticketTypeId)->increment('quantity_held', (int) $group->sum('quantity'));

            foreach ($group as $item) {
                InventoryHold::create([
                    'event_id' => $order->event_id, 'order_id' => $order->id, 'ticket_type_id' => $ticketTypeId, 'seat_id' => $item->seat_id,
                    'user_id' => $order->user_id, 'session_id' => 'retake:'.$order->ulid, 'quantity' => $item->quantity, 'expires_at' => now()->addMinutes(1),
                ]);
            }
        }

        return true;
    }

    /**
     * Use the remaining holds to decide how much stock to release. Group seats by ticket
     * type so each held counter is reduced once.
     */
    private function returnHeldStock(Order $order): void
    {
        $allHolds = $order->holds()->get();

        if ($allHolds->whereNotNull('seat_id')->isNotEmpty()) {
            SeatsChanged::dispatch($order->event()->value('ulid'));
        }

        foreach ($allHolds->groupBy('ticket_type_id') as $ticketTypeId => $holds) {
            TicketType::whereKey($ticketTypeId)->update([
                'quantity_held' => DB::raw('GREATEST(CAST(quantity_held AS SIGNED) - '.(int) $holds->sum('quantity').', 0)'),
            ]);
        }

        $order->holds()->delete();
    }

    /**
     * Replace earlier pending reservations for this event in the same browser session.
     * Leave the buyer's reservations for other events alone.
     */
    private function releaseSessionOrders(Event $event, string $sessionId): void
    {
        $orderIds = InventoryHold::where('event_id', $event->id)->where('session_id', $sessionId)->distinct()->pluck('order_id')->filter();

        Order::whereKey($orderIds)->where('status', OrderStatus::Pending)->get()
            ->each(fn (Order $order) => $this->release($order, OrderStatus::Cancelled, 'replaced'));
    }
}
