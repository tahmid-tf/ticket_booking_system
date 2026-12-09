<?php

namespace App\Listeners;

use App\Events\OrderPaid;
use App\Jobs\DeliverTickets;

class SendTicketsAfterPayment
{
    public function handle(OrderPaid $paid): void
    {
        DeliverTickets::order($paid->order);
    }
}
