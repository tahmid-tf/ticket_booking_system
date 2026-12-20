<?php

namespace App\Support\Tickets;

use App\Enums\TicketStatus;
use App\Events\SeatsChanged;
use App\Models\Ticket;
use App\Models\TicketDeletion;
use App\Models\TicketRestoration;
use App\Models\TicketType;
use App\Models\User;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\DB;
use RuntimeException;

/**
 * Brings a deleted ticket back: it scans again with the same QR code and
 * barcode, and its place is taken off sale. Only when the place is still free
 * and the order is still paid. The restoration is logged for good.
 */
class TicketRestorer
{
    /**
     * Check that the order is still paid and the event is running or upcoming.
     * Lock the ticket type before checking whether its place is still available.
     *
     * @throws RuntimeException when the ticket cannot come back
     */
    public function restore(TicketDeletion $deletion, User $restoredBy, string $reason): TicketRestoration
    {
        return DB::transaction(function () use ($deletion, $restoredBy, $reason) {
            if (TicketRestoration::where('ticket_deletion_id', $deletion->id)->lockForUpdate()->exists()) {
                throw new RuntimeException(__('This ticket was already restored.'));
            }

            $ticket = $deletion->ticket_id === null ? null : Ticket::onlyTrashed()->with(['event', 'order'])->lockForUpdate()->find($deletion->ticket_id);

            if ($ticket === null || $ticket->status !== TicketStatus::Void) {
                throw new RuntimeException(__('This ticket can no longer be restored.'));
            }

            if (! $ticket->order->isPaid()) {
                throw new RuntimeException(__('The order was refunded or cancelled, so this ticket cannot be restored.'));
            }

            if ($ticket->event->hasEnded()) {
                throw new RuntimeException(__('The event has ended, so this ticket cannot be restored.'));
            }

            $type = TicketType::lockForUpdate()->findOrFail($ticket->ticket_type_id);

            if ($type->remaining() < 1) {
                throw new RuntimeException(__(':name is sold out, so this ticket cannot be restored.', ['name' => $type->name]));
            }

            try {
                $ticket->restore();
                $ticket->update(['status' => TicketStatus::Valid]);
            } catch (QueryException $exception) {
                // tickets_one_live_ticket_per_seat: someone else has the seat now.
                throw new RuntimeException(__('Its seat has been sold again, so this ticket cannot be restored.'), previous: $exception);
            }

            $type->increment('quantity_sold');

            if ($ticket->seat_id !== null) {
                SeatsChanged::dispatch($ticket->event->ulid);
            }

            return TicketRestoration::create([
                'organization_id' => $deletion->organization_id,
                'ticket_deletion_id' => $deletion->id,
                'ticket_id' => $ticket->id,
                'restored_by_id' => $restoredBy->id,
                'restored_by_name' => $restoredBy->name,
                'reason' => $reason,
            ]);
        });
    }
}
