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
 * Void a ticket and release its place for resale. Keep the deletion reason and history so
 * the ticket can be restored. Tickets already used for entry cannot be deleted. Refunds are
 * handled separately.
 */
class TicketDeleter
{
    public function __construct(private Inventory $inventory) {}

    /**
     * Check both the ticket and its scan history before releasing stock. A recorded
     * admission prevents deletion even if the ticket currently appears valid.
     *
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
