<?php

namespace App\Support\Tickets;

use App\Models\Order;
use App\Models\Ticket;

/**
 * Create links for email and SMS. Anyone with the link can view and download the ticket.
 * Transferring it requires proof of the holder's phone number.
 */
final class TicketLinks
{
    public static function token(string $ulid): string
    {
        return substr(hash_hmac('sha256', 'ticket-link:'.$ulid, (string) config('app.key')), 0, 12);
    }

    public static function valid(string $ulid, string $token): bool
    {
        return hash_equals(self::token($ulid), $token);
    }

    public static function ticket(Ticket $ticket): string
    {
        return route('tickets.show', [$ticket, self::token($ticket->ulid)]);
    }

    public static function ticketPdf(Ticket $ticket): string
    {
        return route('tickets.pdf', [$ticket, self::token($ticket->ulid)]);
    }

    public static function order(Order $order): string
    {
        return route('orders.tickets', [$order, self::token($order->ulid)]);
    }

    public static function orderPdf(Order $order): string
    {
        return route('orders.tickets.pdf', [$order, self::token($order->ulid)]);
    }
}
