<?php

namespace App\Support\Billing;

/**
 * Per-ticket fees for one ticket type. Amounts in paisa.
 */
final readonly class TicketFees
{
    public function __construct(
        public TicketLine $ticket,
        public int $commissionPerTicket,
        public int $gatewayPerTicket,
        public int $buyerPrice,
    ) {}

    /**
     * @return array{name: string, price: int, quantity: int, commission_per_ticket: int, gateway_per_ticket: int, buyer_price: int}
     */
    public function toArray(): array
    {
        return [
            'name' => $this->ticket->name,
            'price' => $this->ticket->price,
            'quantity' => $this->ticket->quantity,
            'commission_per_ticket' => $this->commissionPerTicket,
            'gateway_per_ticket' => $this->gatewayPerTicket,
            'buyer_price' => $this->buyerPrice,
        ];
    }
}
