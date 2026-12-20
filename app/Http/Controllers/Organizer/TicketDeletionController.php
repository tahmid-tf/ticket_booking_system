<?php

namespace App\Http\Controllers\Organizer;

use App\Http\Controllers\Controller;
use App\Models\Event;
use App\Models\Order;
use App\Models\Organization;
use App\Models\Ticket;
use App\Models\TicketDeletion;
use App\Support\Tickets\TicketDeleter;
use App\Support\Tickets\TicketRestorer;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response;
use RuntimeException;

/**
 * Deleting tickets from orders, and the permanent log of deletions.
 */
class TicketDeletionController extends Controller
{
    public function index(Request $request): Response
    {
        $organization = $this->organization($request);
        Gate::authorize('viewSales', $organization);

        $filters = $request->validate([
            'search' => ['nullable', 'string', 'max:100'],
            'event' => ['nullable', 'string', 'size:26'],
        ]);

        $deletions = TicketDeletion::where('organization_id', $organization->id)
            ->when($filters['event'] ?? null, fn (Builder $query, string $ulid) => $query->whereHas('event', fn (Builder $event) => $event->where('ulid', $ulid)))
            ->when($filters['search'] ?? null, function (Builder $query, string $search) {
                $like = '%'.addcslashes(trim($search), '%_\\').'%';
                $query->where(fn (Builder $query) => $query->where('ticket_number', trim($search))
                    ->orWhere('order_reference', strtoupper(trim($search)))
                    ->orWhere('holder_name', 'like', $like)
                    ->orWhere('holder_phone', 'like', $like)
                    ->orWhere('reason', 'like', $like)
                    ->orWhere('deleted_by_name', 'like', $like));
            })
            ->with(['order:id,ulid', 'restoration'])
            ->latest('created_at')
            ->latest('id')
            ->paginate(25)
            ->withQueryString()
            ->through(fn (TicketDeletion $deletion) => [
                'id' => $deletion->id,
                'deleted_at' => $deletion->created_at->toIso8601String(),
                'ticket_number' => $deletion->ticket_number,
                'ticket_type' => $deletion->ticket_type,
                'seat' => $deletion->seat,
                'holder' => $deletion->holder_name,
                'phone' => $deletion->holder_phone,
                'event' => $deletion->event_title,
                'order_reference' => $deletion->order_reference,
                'order_ulid' => $deletion->order?->ulid,
                'reason' => $deletion->reason,
                'deleted_by' => $deletion->deleted_by_name,
                'restoration' => $deletion->restoration ? ['by' => $deletion->restoration->restored_by_name, 'at' => $deletion->restoration->created_at->toIso8601String(), 'reason' => $deletion->restoration->reason] : null,
            ]);

        return Inertia::render('organizer/deleted-tickets/index', [
            'deletions' => $deletions,
            'filters' => ['search' => $filters['search'] ?? '', 'event' => $filters['event'] ?? ''],
            'canRestore' => $request->user()->can('deleteTickets', $organization),
            'events' => $organization->events()->whereHas('ticketDeletions')->latest('starts_at')->get(['ulid', 'title'])
                ->map(fn (Event $event) => ['ulid' => $event->ulid, 'title' => $event->title])->all(),
        ]);
    }

    /**
     * Verify that the ticket belongs to this order and organization before recording the
     * deletion. Any payment refund is a separate action.
     */
    public function destroy(Request $request, Order $order, Ticket $ticket, TicketDeleter $deleter): RedirectResponse
    {
        $organization = $this->organization($request);
        abort_unless($order->organization_id === $organization->id && $ticket->order_id === $order->id, 404);
        Gate::authorize('deleteTickets', $organization);

        $validated = $request->validate(['reason' => ['required', 'string', 'min:3', 'max:500']]);

        try {
            $deletion = $deleter->delete($ticket, $request->user(), trim($validated['reason']));
        } catch (RuntimeException $exception) {
            throw ValidationException::withMessages(['reason' => $exception->getMessage()]);
        }

        activity('orders')->causedBy($request->user())->performedOn($order)->withProperties(['ticket' => $deletion->ticket_number, 'reason' => $deletion->reason])->log('ticket_deleted');

        return back()->with('success', __('Ticket :number deleted. It no longer scans, and its place is back on sale.', ['number' => $deletion->ticket_number]));
    }

    public function restore(Request $request, TicketDeletion $deletion, TicketRestorer $restorer): RedirectResponse
    {
        $organization = $this->organization($request);
        abort_unless($deletion->organization_id === $organization->id, 404);
        Gate::authorize('deleteTickets', $organization);

        $validated = $request->validate(['reason' => ['required', 'string', 'min:3', 'max:500']]);

        try {
            $restorer->restore($deletion, $request->user(), trim($validated['reason']));
        } catch (RuntimeException $exception) {
            throw ValidationException::withMessages(['reason' => $exception->getMessage()]);
        }

        activity('orders')->causedBy($request->user())->withProperties(['ticket' => $deletion->ticket_number, 'order' => $deletion->order_reference, 'reason' => trim($validated['reason'])])->log('ticket_restored');

        return back()->with('success', __('Ticket :number restored. Its QR code and barcode work again.', ['number' => $deletion->ticket_number]));
    }

    private function organization(Request $request): Organization
    {
        return $request->attributes->get('organization');
    }
}
