<?php

namespace App\Jobs;

use App\Enums\OrderStatus;
use App\Models\Event;
use App\Models\Order;
use App\Notifications\EventCancelledNotification;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Illuminate\Queue\Attributes\Queue;
use Illuminate\Support\Facades\Notification;

/**
 * Queues one email per order of a cancelled event. Runs once: a retry would
 * tell the first buyers twice, and each email retries on its own.
 */
#[Queue('notifications')]
class TellBuyersEventCancelled implements ShouldQueue
{
    use Queueable;

    public int $tries = 1;

    public function __construct(public Event $event) {}

    /**
     * Notify buyers with paid or partially refunded orders that still have a contact email.
     * Fully refunded orders are excluded.
     */
    public function handle(): void
    {
        Order::where('event_id', $this->event->id)
            ->whereIn('status', [OrderStatus::Paid, OrderStatus::PartiallyRefunded])
            ->whereNotNull('buyer_email')
            ->eachById(fn (Order $order) => Notification::route('mail', $order->buyer_email)->notify(new EventCancelledNotification($order)));
    }
}
