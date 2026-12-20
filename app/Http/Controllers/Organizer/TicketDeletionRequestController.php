<?php

namespace App\Http\Controllers\Organizer;

use App\Enums\DeletionRequestStatus;
use App\Enums\ManagerPermission;
use App\Enums\OrganizationRole;
use App\Enums\TicketStatus;
use App\Http\Controllers\Controller;
use App\Models\Order;
use App\Models\Organization;
use App\Models\Ticket;
use App\Models\TicketDeletionRequest;
use App\Notifications\TicketDeletionRequestedNotification;
use App\Support\Tickets\TicketDeleter;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response;
use RuntimeException;

/**
 * Let managers request a ticket deletion. An owner or a manager with deletion permission can
 * review the request.
 */
class TicketDeletionRequestController extends Controller
{
    public function index(Request $request): Response
    {
        $organization = $this->organization($request);
        Gate::authorize('viewOperations', $organization);

        $requests = TicketDeletionRequest::where('organization_id', $organization->id)
            ->with(['order:id,ulid,reference', 'ticket:id,number,holder_name,holder_phone,event_id,ticket_type_id', 'ticket.event:id,title', 'ticket.ticketType:id,name'])
            ->orderByRaw('status = ? desc', [DeletionRequestStatus::Pending->value])
            ->latest()
            ->latest('id')
            ->paginate(25)
            ->through(fn (TicketDeletionRequest $deletionRequest) => [
                'id' => $deletionRequest->id,
                'status' => $deletionRequest->status->value,
                'requested_at' => $deletionRequest->created_at->toIso8601String(),
                'requested_by' => $deletionRequest->requested_by_name,
                'reason' => $deletionRequest->reason,
                'ticket_number' => $deletionRequest->ticket?->number,
                'ticket_type' => $deletionRequest->ticket?->ticketType?->name,
                'holder' => $deletionRequest->ticket?->holder_name,
                'event' => $deletionRequest->ticket?->event?->title,
                'order_reference' => $deletionRequest->order?->reference,
                'order_ulid' => $deletionRequest->order?->ulid,
                'decided_by' => $deletionRequest->decided_by_name,
                'decided_at' => $deletionRequest->decided_at?->toIso8601String(),
                'decision_note' => $deletionRequest->decision_note,
            ]);

        return Inertia::render('organizer/deletion-requests/index', [
            'requests' => $requests,
            'canDecide' => $request->user()->can('deleteTickets', $organization),
        ]);
    }

    /**
     * Keep the ticket usable while the manager waits for a decision. Only one pending
     * deletion request is allowed for the ticket.
     */
    public function store(Request $request, Order $order, Ticket $ticket): RedirectResponse
    {
        $organization = $this->organization($request);
        abort_unless($order->organization_id === $organization->id && $ticket->order_id === $order->id, 404);
        Gate::authorize('requestTicketDeletion', $organization);

        $validated = $request->validate(['reason' => ['required', 'string', 'min:3', 'max:500']]);

        if ($ticket->status !== TicketStatus::Valid || $ticket->checked_in_at !== null) {
            throw ValidationException::withMessages(['reason' => __('Only valid tickets that have not been checked in can be deleted.')]);
        }

        if (TicketDeletionRequest::pending()->where('ticket_id', $ticket->id)->exists()) {
            throw ValidationException::withMessages(['reason' => __('A deletion request for this ticket is already waiting for an owner.')]);
        }

        $deletionRequest = TicketDeletionRequest::create([
            'organization_id' => $organization->id,
            'order_id' => $order->id,
            'ticket_id' => $ticket->id,
            'requested_by_id' => $request->user()->id,
            'requested_by_name' => $request->user()->name,
            'reason' => trim($validated['reason']),
        ]);

        // Everyone who may answer: owners, and managers allowed to delete tickets.
        $deciders = $organization->members()
            ->wherePivotIn('role', [OrganizationRole::Owner->value, OrganizationRole::Manager->value])
            ->whereNotNull('email')
            ->whereNull('frozen_at')
            ->get()
            ->filter(fn ($member) => $member->pivot->role === OrganizationRole::Owner
                || in_array(ManagerPermission::DeleteTickets->value, $member->pivot->permissions ?? [], true));
        Notification::send($deciders, new TicketDeletionRequestedNotification($deletionRequest));

        activity('orders')->causedBy($request->user())->performedOn($order)
            ->withProperties(['ticket' => $ticket->number, 'reason' => $deletionRequest->reason])->log('ticket_deletion_requested');

        return back()->with('success', __('Request sent. An owner will approve or reject it; the ticket keeps working until then.'));
    }

    /**
     * Deletes the ticket, keeping the manager's reason and name in the permanent log.
     */
    public function approve(Request $request, TicketDeletionRequest $deletionRequest, TicketDeleter $deleter): RedirectResponse
    {
        $this->authorizeDecision($request, $deletionRequest);

        try {
            $deletion = DB::transaction(function () use ($request, $deletionRequest, $deleter) {
                $locked = TicketDeletionRequest::lockForUpdate()->findOrFail($deletionRequest->id);
                abort_unless($locked->isPending(), 409, __('This request was already answered.'));

                $ticket = Ticket::findOrFail($locked->ticket_id);
                $reason = Str::limit(__('Requested by :name: :reason', ['name' => $locked->requested_by_name, 'reason' => $locked->reason]), 497);
                $deletion = $deleter->delete($ticket, $request->user(), $reason);

                $locked->update([
                    'status' => DeletionRequestStatus::Approved,
                    'decided_by_id' => $request->user()->id,
                    'decided_by_name' => $request->user()->name,
                    'decided_at' => now(),
                    'ticket_deletion_id' => $deletion->id,
                ]);

                return $deletion;
            });
        } catch (RuntimeException $exception) {
            throw ValidationException::withMessages(['request' => $exception->getMessage()]);
        }

        activity('orders')->causedBy($request->user())->withProperties(['ticket' => $deletion->ticket_number, 'request' => $deletionRequest->id])->log('ticket_deletion_approved');

        return back()->with('success', __('Ticket :number deleted. It no longer scans, and its place is back on sale.', ['number' => $deletion->ticket_number]));
    }

    /**
     * Update only a pending request so a reviewer cannot overwrite a decision made while
     * the page was open.
     */
    public function reject(Request $request, TicketDeletionRequest $deletionRequest): RedirectResponse
    {
        $this->authorizeDecision($request, $deletionRequest);
        $validated = $request->validate(['note' => ['nullable', 'string', 'max:500']]);

        $rejected = TicketDeletionRequest::whereKey($deletionRequest->id)->pending()->update([
            'status' => DeletionRequestStatus::Rejected,
            'decided_by_id' => $request->user()->id,
            'decided_by_name' => $request->user()->name,
            'decision_note' => filled($validated['note'] ?? null) ? trim($validated['note']) : null,
            'decided_at' => now(),
            'updated_at' => now(),
        ]);
        abort_unless($rejected === 1, 409, __('This request was already answered.'));

        activity('orders')->causedBy($request->user())->withProperties(['request' => $deletionRequest->id])->log('ticket_deletion_rejected');

        return back()->with('success', __('Request rejected. The ticket keeps working.'));
    }

    private function authorizeDecision(Request $request, TicketDeletionRequest $deletionRequest): void
    {
        abort_unless($deletionRequest->organization_id === $this->organization($request)->id, 404);
        Gate::authorize('deleteTickets', $this->organization($request));
    }

    private function organization(Request $request): Organization
    {
        return $request->attributes->get('organization');
    }
}
