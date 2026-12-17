<?php

namespace App\Support\Tickets;

use App\Enums\ScanResult;
use App\Enums\TicketStatus;
use App\Models\Ticket;
use App\Models\TicketDeletion;
use App\Models\User;
use App\Support\Checkout\Inventory;
use Illuminate\Support\Facades\DB;
use RuntimeException;

/**
 * Deletes a ticket an organizer no longer wants to honour. The ticket is voided
 * and soft deleted, so scanners refuse it, its history stays intact and it can
 * be restored; the place goes back on sale and the reason is logged for good.
 * A ticket that was ever let in cannot be deleted. No money moves: refunds are
 * a separate action.
 */
class TicketDeleter
{
    public function __construct(private Inventory $inventory) {}

    /**
     * @throws RuntimeException when the ticket is not valid any more
     */
    public function delete(Ticket $ticket, User $deletedBy, string $reason): TicketDeletion
    {
        return DB::transaction(function () use ($ticket, $deletedBy, $reason) {
            $ticket = Ticket::with(['event', 'order', 'ticketType', 'seat'])->lockForUpdate()->findOrFail($ticket->id);

            if ($ticket->status !== TicketStatus::Valid || $ticket->checked_in_at !== null || $ticket->scanLogs()->where('result', ScanResult::Valid)->exists()) {
                throw new RuntimeException(__('Only valid tickets that have not been checked in can be deleted.'));
            }

            $ticket->update(['status' => TicketStatus::Void]);
            $ticket->delete();
            $this->inventory->restock(collect([$ticket]));

            return TicketDeletion::create([
                'organization_id' => $ticket->event->organization_id,
                'event_id' => $ticket->event_id,
                'order_id' => $ticket->order_id,
                'ticket_id' => $ticket->id,
                'deleted_by_id' => $deletedBy->id,
                'deleted_by_name' => $deletedBy->name,
                'event_title' => $ticket->event->title,
                'order_reference' => $ticket->order->reference,
                'ticket_number' => $ticket->number,
                'ticket_type' => $ticket->ticketType?->name,
                'seat' => $ticket->seat?->label,
                'holder_name' => $ticket->holder_name,
                'holder_phone' => $ticket->holder_phone,
                'holder_email' => $ticket->holder_email,
                'reason' => $reason,
            ]);
        });
    }
}
