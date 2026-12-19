<?php

namespace App\Http\Controllers\Organizer;

use App\Http\Controllers\Controller;
use App\Models\Event;
use App\Models\Organization;
use App\Support\Payouts\EventPayouts;
use App\Support\Payouts\PayoutCalculator;
use App\Support\Payouts\PayoutException;
use App\Support\Payouts\PayoutWorking;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response;

/**
 * Asking to cancel an event: the reason, where to send the ticket money, and
 * what has to go back to buyers. An admin confirms or rejects it on the
 * Payouts page (see EventPayouts::requestCancellation).
 */
class EventCancellationController extends Controller
{
    public function __construct(private EventPayouts $payouts, private PayoutCalculator $calculator) {}

    public function create(Request $request, Event $event): Response|RedirectResponse
    {
        $organization = $this->authorizeEvent($request, $event);

        if (! $event->canBeCancelled()) {
            return redirect()->route('organizer.events.index')->with('error', __('Only published events that have not ended can be cancelled.'));
        }

        $breakdown = $this->calculator->forEvent($event);

        return Inertia::render('organizer/events/cancel', [
            'event' => [
                'ulid' => $event->ulid,
                'title' => $event->title,
                'starts_at' => $event->starts_at->toIso8601String(),
                'ends_at' => $event->ends_at?->toIso8601String(),
            ],
            'tickets' => $breakdown->tickets,
            'youReceive' => $breakdown->due(),
            'owedToBuyers' => $this->payouts->owedToBuyers($event),
            'sections' => $breakdown->lastEntryId > 0 ? (new PayoutWorking)->sections($breakdown, forOrganizer: true) : [],
            'account' => $organization->defaultPayoutAccount()?->present(),
            'accountNameSuggestion' => $organization->legal_name ?? $organization->name,
        ]);
    }

    public function store(Request $request, Event $event): RedirectResponse
    {
        $organization = $this->authorizeEvent($request, $event);
        $validated = $request->validate(['reason' => ['required', 'string', 'min:10', 'max:1000']]);

        try {
            $this->payouts->requestCancellation($event, $organization->defaultPayoutAccount(), $request->user(), $validated['reason']);
        } catch (PayoutException $exception) {
            throw ValidationException::withMessages(['cancellation' => $exception->getMessage()]);
        }

        return redirect()->route('organizer.payouts.index')->with('success', __('Cancellation requested. Ticket sales have stopped while we review it.'));
    }

    private function authorizeEvent(Request $request, Event $event): Organization
    {
        /** @var Organization $organization */
        $organization = $request->attributes->get('organization');
        abort_unless($event->organization_id === $organization->id, 404);
        Gate::authorize('cancelEvents', $organization);

        return $organization;
    }
}
