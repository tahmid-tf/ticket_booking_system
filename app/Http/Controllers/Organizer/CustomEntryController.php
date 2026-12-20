<?php

namespace App\Http\Controllers\Organizer;

use App\Enums\EventStatus;
use App\Http\Controllers\Controller;
use App\Http\Requests\Organizer\StoreCustomEntriesRequest;
use App\Models\Event;
use App\Models\Organization;
use App\Models\TicketType;
use App\Support\Checkout\CheckoutException;
use App\Support\Checkout\CustomEntries;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response;

/**
 * Organizers add tickets by hand for guests or cash sales, several at a time.
 */
class CustomEntryController extends Controller
{
    public function create(Request $request): Response
    {
        $organization = $this->organization($request);
        Gate::authorize('addCustomEntries', $organization);

        $events = $organization->events()
            ->where('status', EventStatus::Published)
            ->with(['ticketTypes' => fn ($query) => $query->where('is_seated', false)->orderBy('sort_order')->orderBy('id')])
            ->orderBy('starts_at')
            ->get()
            ->reject(fn (Event $event) => ! $event->acceptsCustomEntries() || $event->ticketTypes->isEmpty())
            ->values();

        return Inertia::render('organizer/orders/custom', [
            'events' => $events->map(fn (Event $event) => [
                'ulid' => $event->ulid,
                'title' => $event->title,
                'starts_at' => $event->starts_at?->toIso8601String(),
                'ticket_types' => $event->ticketTypes->map(fn (TicketType $type) => ['id' => $type->id, 'name' => $type->name, 'remaining' => $type->remaining()]),
            ]),
            'selected' => $request->query('event'),
            'maxEntries' => CustomEntries::MAX_PER_BATCH,
        ]);
    }

    /**
     * Check that the event still accepts guests and cash sales before adding the group
     * through CustomEntries.
     */
    public function store(StoreCustomEntriesRequest $request, Event $event, CustomEntries $customEntries): RedirectResponse
    {
        $organization = $this->organization($request);
        abort_unless($event->organization_id === $organization->id, 404);
        Gate::authorize('addCustomEntries', $organization);

        if (! $event->acceptsCustomEntries()) {
            throw ValidationException::withMessages(['entries' => __('Custom entries can only be added to published events that have not ended.')]);
        }

        try {
            $orders = $customEntries->add($event, $request->entries(), $request->user(), $request->validated('remarks'));
        } catch (CheckoutException $exception) {
            throw ValidationException::withMessages(['entries' => $exception->getMessage()]);
        }

        activity('orders')->causedBy($request->user())->performedOn($event)->withProperties(['orders' => $orders->pluck('reference')->all(), 'remarks' => $request->validated('remarks')])->log('custom_entries_added');

        return redirect()->route('organizer.orders.index', ['event' => $event->ulid])
            ->with('success', trans_choice('{1} Added 1 entry. The ticket is on its way by SMS and email.|[2,*] Added :count entries. Tickets are on their way by SMS and email.', $orders->count(), ['count' => $orders->count()]));
    }

    private function organization(Request $request): Organization
    {
        return $request->attributes->get('organization');
    }
}
