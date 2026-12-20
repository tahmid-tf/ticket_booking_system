<?php

namespace App\Support\Access;

use App\Enums\OrderStatus;
use App\Enums\TicketStatus;
use App\Models\Event;
use App\Models\Order;
use App\Models\OrderItem;
use App\Models\Ticket;
use App\Support\Checkout\CheckoutException;
use Illuminate\Database\Eloquent\Builder;

/**
 * Caps how many tickets one buyer can get for an event across all their
 * orders, matched by account, phone number or email address.
 */
class BuyerLimits
{
    /**
     * Tickets this buyer already has or is holding for the event.
     */
    public function held(Event $event, ?int $userId, ?string $phone, ?string $email, ?int $exceptOrderId = null): int
    {
        if ($userId === null && blank($phone) && blank($email)) {
            return 0;
        }

        $orders = Order::query()
            ->where('event_id', $event->id)
            ->when($exceptOrderId !== null, fn (Builder $query) => $query->whereKeyNot($exceptOrderId))
            ->where(function (Builder $query) use ($userId, $phone, $email) {
                $query->when($userId !== null, fn (Builder $query) => $query->orWhere('user_id', $userId))
                    ->when(filled($phone), fn (Builder $query) => $query->orWhere('buyer_phone', $phone))
                    ->when(filled($email), fn (Builder $query) => $query->orWhere('buyer_email', $email));
            });

        $sold = Ticket::query()
            ->whereIn('order_id', (clone $orders)->whereIn('status', [OrderStatus::Paid, OrderStatus::PartiallyRefunded])->select('id'))
            ->whereIn('status', [TicketStatus::Valid, TicketStatus::Used])
            ->count();

        $holding = (int) OrderItem::query()
            ->whereIn('order_id', (clone $orders)->where('status', OrderStatus::Pending)->where('expires_at', '>', now())->select('id'))
            ->sum('quantity');

        return $sold + $holding;
    }

    /**
     * Count existing tickets and holds against the buyer's limit. When checking an open
     * order, exclude it from that count before adding its requested quantity.
     *
     * @throws CheckoutException when the buyer would go over the event's limit
     */
    public function ensure(Event $event, int $adding, ?int $userId, ?string $phone, ?string $email, ?int $exceptOrderId = null): void
    {
        if ($event->max_per_buyer === null) {
            return;
        }

        $held = $this->held($event, $userId, $phone, $email, $exceptOrderId);

        if ($held + $adding > $event->max_per_buyer) {
            throw new CheckoutException($held === 0
                ? __('You can buy up to :max tickets for this event.', ['max' => $event->max_per_buyer])
                : __('You can buy up to :max tickets for this event. You already have :count.', ['max' => $event->max_per_buyer, 'count' => $held]));
        }
    }

    /**
     * Ensure the limit for an open order, now that its buyer details are known.
     *
     * @throws CheckoutException
     */
    public function ensureForOrder(Order $order, ?string $phone = null, ?string $email = null): void
    {
        $this->ensure(
            $order->event,
            (int) $order->items()->sum('quantity'),
            $order->user_id,
            $phone ?? $order->buyer_phone,
            $email ?? $order->buyer_email,
            $order->id,
        );
    }
}
