<?php

namespace App\Listeners;

use App\Events\OrderPaid;
use App\Jobs\DeliverTickets;

/**
 * Hand off ticket delivery after payment. DeliverTickets queues each channel separately
 * so a failed SMS can retry independently of email.
 */
class SendTicketsAfterPayment
{
    /**
     * OrderPaid runs after the order commits, so delivery jobs can look up the newly issued
     * tickets as soon as they start.
     */
    public function handle(OrderPaid $paid): void
    {
        DeliverTickets::order($paid->order);
    }
}
