<?php

namespace App\Http\Controllers\Organizer;

use App\Enums\PayoutAccountType;
use App\Http\Controllers\Controller;
use App\Http\Requests\Organizer\StorePayoutAccountRequest;
use App\Models\LedgerEntry;
use App\Models\Organization;
use App\Models\Payout;
use App\Models\PayoutAccount;
use App\Models\Settlement;
use App\Support\Money;
use App\Support\Payouts\PayoutException;
use App\Support\Payouts\PayoutLedger;
use App\Support\Payouts\SettlementStatement;
use App\Support\PhoneNumber;
use Barryvdh\DomPDF\Facade\Pdf;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response as HttpResponse;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Traits\Localizable;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response;

/**
 * The organizer's payout centre: balance, settlements, payouts and the ledger.
 */
class PayoutController extends Controller
{
    use Localizable;

    public function __construct(private PayoutLedger $ledger) {}

    public function index(Request $request): Response
    {
        $organization = $this->organization($request);
        Gate::authorize('managePayouts', $organization);

        $plan = $organization->currentPlan();
        $defaultAccount = $organization->payoutAccounts()->where('is_default', true)->latest('id')->first();

        return Inertia::render('organizer/payouts/index', [
            'summary' => $this->ledger->summary($organization),
            'schedule' => [
                'delay_days' => $plan?->payout_delay_days ?? 5,
                'weekly' => $this->ledger->paysWeekly($organization),
                'reserve_percent' => PayoutLedger::RESERVE_BPS / 100,
                'minimum' => PayoutLedger::MINIMUM_PAYOUT,
            ],
            'accounts' => $organization->payoutAccounts()->whereNotNull('verified_at')->orderByDesc('is_default')->get()->map(fn (PayoutAccount $account) => [
                'id' => $account->id,
                'label' => trim($account->account_name.' · '.$account->display_hint, ' ·'),
            ]),
            'defaultAccount' => $defaultAccount ? [
                'type' => $defaultAccount->type->value,
                'account_name' => $defaultAccount->account_name,
                'display_hint' => $defaultAccount->display_hint,
                'verified' => $defaultAccount->verified_at !== null,
            ] : null,
            'accountNameSuggestion' => $organization->legal_name ?? $organization->name,
            'hasOpenRequest' => $organization->payouts()->whereNull('settlement_id')->whereIn('status', ['pending', 'processing'])->exists(),
            'settlements' => $organization->settlements()->with('event:id,title')->latest('id')->limit(50)->get()->map(fn (Settlement $settlement) => [
                'ulid' => $settlement->ulid,
                'event' => $settlement->event?->title,
                'period_end' => $settlement->period_end->toIso8601String(),
                'gross' => $settlement->gross,
                'deductions' => $settlement->gross - $settlement->net,
                'net' => $settlement->net,
                'status' => $settlement->status->value,
            ]),
            'payouts' => $organization->payouts()->with('account')->latest('id')->limit(50)->get()->map(fn (Payout $payout) => [
                'ulid' => $payout->ulid,
                'amount' => $payout->amount,
                'account' => $payout->account?->display_hint ?? $payout->account?->account_name,
                'status' => $payout->status->value,
                'reference' => $payout->reference,
                'failure_reason' => $payout->failure_reason,
                'requested' => $payout->settlement_id === null,
                'created_at' => $payout->created_at->toIso8601String(),
                'paid_at' => $payout->paid_at?->toIso8601String(),
            ]),
            'ledger' => $organization->ledgerEntries()->with('event:id,title')->latest('id')->limit(30)->get()->map(fn (LedgerEntry $entry) => [
                'id' => $entry->id,
                'type' => $entry->type->value,
                'description' => $entry->description ?? $entry->event?->title,
                'amount' => $entry->amount,
                'balance_after' => $entry->balance_after,
                'created_at' => $entry->created_at->toIso8601String(),
            ]),
        ]);
    }

    public function store(Request $request): RedirectResponse
    {
        $organization = $this->organization($request);
        Gate::authorize('managePayouts', $organization);

        $validated = $request->validate([
            'payout_account_id' => ['required', 'integer'],
            'amount' => ['required', 'decimal:0,2', 'min:1'],
        ]);

        $account = $organization->payoutAccounts()->findOrFail($validated['payout_account_id']);

        try {
            $payout = $this->ledger->request($organization, $account, Money::fromTaka((string) $validated['amount']), $request->user());
        } catch (PayoutException $exception) {
            throw ValidationException::withMessages(['amount' => $exception->getMessage()]);
        }

        activity('payouts')->causedBy($request->user())->performedOn($payout)->log('payout_requested');

        return back()->with('success', __('Payout requested. Our finance team usually sends it within one working day.'));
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
            $hint = ucfirst($type->value).' ••'.substr($wallet, -3);
        }

        DB::transaction(function () use ($organization, $request, $type, $details, $hint) {
            $organization->payoutAccounts()->where('is_default', true)->update(['is_default' => false]);
            $organization->payoutAccounts()->create([
                'type' => $type,
                'account_name' => $request->string('account_name'),
                'details' => $details,
                'display_hint' => $hint,
                'is_default' => true,
            ]);
        });

        activity('organizer')->causedBy($request->user())->performedOn($organization)
            ->withProperties(['account' => $hint])->log('payout_account_added');

        return back()->with('success', __('Payout account saved. We check it before the first payout.'));
    }

    public function statement(Request $request, Settlement $settlement): HttpResponse
    {
        $organization = $this->organization($request);
        abort_unless($settlement->organization_id === $organization->id, 404);
        Gate::authorize('managePayouts', $organization);

        $settlement->loadMissing(['organization', 'event', 'payouts']);
        $statement = SettlementStatement::for($settlement);

        // Statements are issued in English (the PDF font has no Bangla glyphs).
        $pdf = $this->withLocale('en', fn () => Pdf::loadView('invoices.settlement', ['settlement' => $settlement, 'statement' => $statement])->output());

        return response($pdf, 200, [
            'Content-Type' => 'application/pdf',
            'Content-Disposition' => 'attachment; filename="'.$statement['number'].'.pdf"',
        ]);
    }

    private function organization(Request $request): Organization
    {
        return $request->attributes->get('organization');
    }
}
