<?php

namespace App\Listeners;

use App\Enums\OrderStatus;
use App\Events\EventCancelled;
use App\Models\Order;
use App\Support\Checkout\Inventory;
use App\Support\Checkout\Refunds;
use Illuminate\Contracts\Queue\ShouldQueue;

/**
 * Close pending checkouts and refund paid orders, including fees, when EventPublisher
 * dispatches EventCancelled.
 */
class RefundCancelledEventOrders implements ShouldQueue
{
    public int $tries = 3;

    public function __construct(private Refunds $refunds, private Inventory $inventory) {}

    /**
     * Release unpaid reservations first. Refund the remaining balance of paid and partially
     * refunded orders, including fees.
     */
    public function handle(EventCancelled $cancelled): void
    {
        $event = $cancelled->event;

        Order::where('event_id', $event->id)->where('status', OrderStatus::Pending)
            ->each(fn (Order $order) => $this->inventory->release($order, OrderStatus::Cancelled, 'event_cancelled'));

        Order::where('event_id', $event->id)->whereIn('status', [OrderStatus::Paid, OrderStatus::PartiallyRefunded])
            ->each(fn (Order $order) => $this->refunds->refundOrder($order, __('Event cancelled by the organizer'), $cancelled->cancelledBy, includeFees: true));
    }
}
