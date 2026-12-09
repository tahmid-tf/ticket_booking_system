<?php

namespace App\Support\Tickets;

use App\Enums\TicketStatus;
use App\Jobs\DeliverTickets;
use App\Models\Ticket;
use App\Models\TicketTransfer;
use App\Models\User;
use App\Support\Checkout\CheckoutException;
use Illuminate\Support\Facades\DB;

/**
 * Official transfer: the old code stops working and the new holder gets a
 * freshly signed ticket with new codes (same seat, same order).
 */
class TicketTransferrer
{
    /**
     * @param  array{name: string, phone: string, email: string|null}  $recipient
     */
    public function transfer(Ticket $ticket, array $recipient, ?User $by = null): Ticket
    {
        $fromName = (string) $ticket->holder_name;

        $newTicket = DB::transaction(function () use ($ticket, $recipient, $by) {
            $ticket = Ticket::whereKey($ticket->id)->with('event')->lockForUpdate()->firstOrFail();

            if ($ticket->status !== TicketStatus::Valid || $ticket->checked_in_at !== null || ! $ticket->event->starts_at->isFuture()) {
                throw new CheckoutException(__('This ticket can no longer be transferred.'));
            }

            if ($ticket->holder_phone === $recipient['phone']) {
                throw new CheckoutException(__('This ticket is already held by that number.'));
            }

            // Free the seat's live-ticket slot before issuing the replacement.
            $ticket->update(['status' => TicketStatus::Transferred]);

            $ulid = (new Ticket)->newUniqueId();
            $newTicket = Ticket::create([
                'ulid' => $ulid,
                'order_id' => $ticket->order_id,
                'order_item_id' => $ticket->order_item_id,
                'event_id' => $ticket->event_id,
                'ticket_type_id' => $ticket->ticket_type_id,
                'seat_id' => $ticket->seat_id,
                'holder_name' => $recipient['name'],
                'holder_phone' => $recipient['phone'],
                'holder_email' => $recipient['email'],
                'status' => TicketStatus::Valid,
                'signature' => Ticket::sign($ulid, $ticket->event->ticket_secret),
            ]);

            TicketTransfer::create([
                'from_ticket_id' => $ticket->id,
                'to_ticket_id' => $newTicket->id,
                'from_user_id' => $by?->id,
                'to_name' => $recipient['name'],
                'to_phone' => $recipient['phone'],
                'to_email' => $recipient['email'],
            ]);

            return $newTicket;
        });

        DeliverTickets::ticket($newTicket, $fromName);

        return $newTicket;
    }
}
