<?php

namespace App\Jobs;

use App\Models\Order;
use App\Models\Ticket;
use App\Support\Tickets\TicketDelivery;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Illuminate\Queue\Attributes\Queue;

/**
 * Sends tickets over one channel. One job per channel, so a failing SMS
 * gateway does not hold back (or resend) the email.
 */
#[Queue('notifications')]
class DeliverTickets implements ShouldQueue
{
    use Queueable;

    public const EMAIL = 'email';

    public const SMS = 'sms';

    public int $tries = 4;

    /** @var list<int> */
    public array $backoff = [30, 120, 600];

    public function __construct(public string $channel, public ?Order $order = null, public ?Ticket $ticket = null, public ?string $transferredFrom = null) {}

    public static function order(Order $order): void
    {
        self::dispatch(self::EMAIL, $order);
        self::dispatch(self::SMS, $order);
    }

    /**
     * Send just the selected ticket to its holder. Transfers and resends must leave the
     * other tickets in the buyer's order alone.
     */
    public static function ticket(Ticket $ticket, ?string $transferredFrom = null): void
    {
        self::dispatch(self::EMAIL, ticket: $ticket, transferredFrom: $transferredFrom);
        self::dispatch(self::SMS, ticket: $ticket, transferredFrom: $transferredFrom);
    }

    /**
     * Choose the recipient from the job payload. A single ticket goes to its current
     * holder, while an order delivery goes to the buyer.
     */
    public function handle(TicketDelivery $delivery): void
    {
        match (true) {
            $this->ticket !== null && $this->channel === self::EMAIL => $delivery->emailTicket($this->ticket, $this->transferredFrom),
            $this->ticket !== null => $delivery->smsTicket($this->ticket, $this->transferredFrom),
            $this->channel === self::EMAIL => $delivery->emailOrder($this->order),
            default => $delivery->smsOrder($this->order),
        };
    }
}
