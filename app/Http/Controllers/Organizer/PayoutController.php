<?php

namespace App\Http\Controllers\Organizer;

use App\Enums\EventPayoutState;
use App\Enums\PayoutAccountType;
use App\Enums\PayoutStatus;
use App\Http\Controllers\Controller;
use App\Http\Requests\Organizer\StorePayoutAccountRequest;
use App\Models\Event;
use App\Models\Organization;
use App\Models\Payout;
use App\Models\Settlement;
use App\Support\Payouts\EventPayouts;
use App\Support\Payouts\PayoutCalculator;
use App\Support\Payouts\PayoutException;
use App\Support\Payouts\PayoutLedger;
use App\Support\Payouts\PayoutWorking;
use App\Support\Payouts\SettlementStatement;
use App\Support\PhoneNumber;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response as HttpResponse;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response;
use Symfony\Component\HttpFoundation\Response as SymfonyResponse;

/**
 * Show earnings for each finished event and track payout and cancellation requests.
 */
class PayoutController extends Controller
{
    public function __construct(private PayoutLedger $ledger, private PayoutCalculator $calculator, private EventPayouts $payouts) {}

    public function index(Request $request): Response
    {
        $organization = $this->organization($request);
        Gate::authorize('managePayouts', $organization);

        return Inertia::render('organizer/payouts/index', [
            'summary' => [
                ...$this->ledger->summary($organization),
                'paid' => (int) $organization->payouts()->where('status', PayoutStatus::Paid)->sum('amount'),
            ],
            'account' => $organization->defaultPayoutAccount()?->present(),
            'accountNameSuggestion' => $organization->legal_name ?? $organization->name,
            'isVerified' => $organization->isVerified(),
            'events' => EventPayouts::events()
                ->where('organization_id', $organization->id)
                ->with(['latestPayout', 'payouts' => fn ($query) => $query->with(['account', 'media', 'settlement:id,ulid'])->latest('id')])
                ->orderByRaw('coalesce(ends_at, starts_at) desc')
                ->paginate(15)
                ->through(fn (Event $event) => $this->presentEvent($event->setRelation('organization', $organization))),
        ]);
    }

    /**
     * Request a payout for one finished event.
     */
    public function store(Request $request, Event $event): RedirectResponse
    {
        $organization = $this->organization($request);
        abort_unless($event->organization_id === $organization->id, 404);
        Gate::authorize('managePayouts', $organization);

        $validated = $request->validate(['note' => ['nullable', 'string', 'max:1000']]);
        $account = $organization->defaultPayoutAccount();

        if ($account === null) {
            throw ValidationException::withMessages(['payout' => __('Add a payout account first, so we know where to send the money.')]);
        }

        try {
            $this->payouts->request($event, $account, $request->user(), $validated['note'] ?? null);
        } catch (PayoutException $exception) {
            throw ValidationException::withMessages(['payout' => $exception->getMessage()]);
        }

        return back()->with('success', __('Payout requested. We will review it and let you know.'));
    }

    /**
     * Save a new default payout account. Earlier accounts stay on record for past payouts.
     */
    public function storeAccount(StorePayoutAccountRequest $request): RedirectResponse
    {
        $organization = $this->organization($request);
        $type = $request->enum('type', PayoutAccountType::class);

        if ($type === PayoutAccountType::Bank) {
            $details = $request->safe()->only('bank_name', 'branch', 'account_number', 'routing_number');
            $hint = "{$details['bank_name']} ••".substr($details['account_number'], -4);
        } else {
            $wallet = PhoneNumber::normalize($request->string('wallet_number'));
            $details = ['wallet_number' => $wallet];
            $hint = ($type === PayoutAccountType::Bkash ? 'bKash' : 'Nagad').' ••'.substr($wallet, -3);
        }

        DB::transaction(function () use ($organization, $request, $type, $details, $hint) {
            $organization->payoutAccounts()->where('is_default', true)->update(['is_default' => false]);
            $account = $organization->payoutAccounts()->create([
                'type' => $type,
                'account_name' => $request->string('account_name'),
                'details' => $details,
                'display_hint' => $hint,
                'is_default' => true,
            ]);

            // A request still waiting is paid to the new account, never to the one just replaced.
            $organization->payouts()->open()->update(['payout_account_id' => $account->id]);
        });

        activity('organizer')->causedBy($request->user())->performedOn($organization)
            ->withProperties(['account' => $hint])->log('payout_account_added');

        return back()->with('success', __('Payout account saved.'));
    }

    /**
     * The transaction copy an admin attached to a payout.
     */
    public function proof(Request $request, Payout $payout): SymfonyResponse
    {
        $organization = $this->organization($request);
        abort_unless($payout->organization_id === $organization->id, 404);
        Gate::authorize('managePayouts', $organization);
        abort_if(($proof = $payout->proof()) === null, 404);

        return $proof->toInlineResponse($request);
    }

    /**
     * How a finished event's payout is worked out, as a PDF.
     */
    public function calculation(Request $request, string $event, SettlementStatement $statement): HttpResponse
    {
        $organization = $this->organization($request);
        Gate::authorize('managePayouts', $organization);

        return $statement->downloadCalculation(EventPayouts::events()->where('organization_id', $organization->id)->where('ulid', $event)->firstOrFail());
    }

    public function statement(Request $request, Settlement $settlement, SettlementStatement $statement): HttpResponse
    {
        $organization = $this->organization($request);
        abort_unless($settlement->organization_id === $organization->id, 404);
        Gate::authorize('managePayouts', $organization);

        return $statement->download($settlement);
    }

    /**
     * Build the payout figures and available actions together. A cancellation also needs
     * the amount the organizer owes buyers.
     *
     * @return array<string, mixed>
     */
    private function presentEvent(Event $event): array
    {
        $breakdown = $this->calculator->forEvent($event);
        $state = $this->payouts->state($event, $breakdown);

        return [
            'ulid' => $event->ulid,
            'title' => $event->title,
            'ended_at' => ($event->ends_at ?? $event->starts_at)->toIso8601String(),
            'state' => $state->value,
            'owed_to_buyers' => in_array($state, [EventPayoutState::CancellationRequested, EventPayoutState::Cancelled], true) ? $this->payouts->owedToBuyers($event) : 0,
            'can_request' => in_array($state, [EventPayoutState::NotRequested, EventPayoutState::Rejected], true) && $event->isPayable() && $breakdown->payable() > 0,
            // Settled events have nothing new to work out; their statement has the figures.
            'breakdown' => $breakdown->lastEntryId > 0 ? [
                'payable' => $breakdown->payable(),
                'sections' => (new PayoutWorking)->sections($breakdown, forOrganizer: true),
            ] : null,
            'payouts' => $event->payouts->map(fn (Payout $payout) => [
                'ulid' => $payout->ulid,
                'amount' => $payout->amount,
                'status' => $payout->status->value,
                'is_cancellation' => $payout->is_cancellation,
                'account' => $payout->account?->fullLabel(),
                'requested' => $payout->requested_by !== null,
                'created_at' => $payout->created_at->toIso8601String(),
                'answered_at' => ($payout->paid_at ?? $payout->rejected_at)?->toIso8601String(),
                'note' => $payout->request_note,
                'reference' => $payout->reference,
                'remarks' => $payout->remarks,
                'has_proof' => $payout->proof() !== null,
                'settlement' => $payout->settlement?->ulid,
            ])->values(),
        ];
    }

    private function organization(Request $request): Organization
    {
        return $request->attributes->get('organization');
    }
}
