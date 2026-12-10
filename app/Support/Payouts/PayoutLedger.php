<?php

namespace App\Support\Payouts;

use App\Enums\EventStatus;
use App\Enums\LedgerEntryType;
use App\Enums\PayoutStatus;
use App\Enums\SettlementStatus;
use App\Models\Event;
use App\Models\LedgerEntry;
use App\Models\Organization;
use App\Models\Payout;
use App\Models\PayoutAccount;
use App\Models\Settlement;
use App\Models\User;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/**
 * What an organizer is owed and when it can be paid out.
 *
 * Money from an event is held until the event is settled (its end plus the
 * plan's payout delay). Verified organizers on a plan with weekly payouts get
 * their unsettled sales early, less a reserve against refunds.
 */
class PayoutLedger
{
    /** Share of unsettled sales kept back on weekly-payout plans. */
    public const RESERVE_BPS = 2_000;

    /** Smallest payout worth a bank or bKash transfer, in paisa. */
    public const MINIMUM_PAYOUT = 50_000;

    /**
     * @return array{balance: int, held: int, in_payout: int, available: int}
     */
    public function summary(Organization $organization): array
    {
        $balance = $organization->balance();
        $held = $this->held($organization);
        $inPayout = (int) $organization->payouts()->whereIn('status', [PayoutStatus::Pending, PayoutStatus::Processing])->sum('amount');

        return [
            'balance' => $balance,
            'held' => $held,
            'in_payout' => $inPayout,
            'available' => max(0, $balance - $held - $inPayout),
        ];
    }

    public function available(Organization $organization): int
    {
        return $this->summary($organization)['available'];
    }

    /**
     * Money from events that are not settled yet, after the weekly-payout reserve.
     */
    public function held(Organization $organization): int
    {
        $unsettled = $this->unsettledByEvent($organization)->sum();

        if ($unsettled <= 0) {
            // Unsettled refunds already lowered the balance; nothing extra to hold.
            return 0;
        }

        return $this->paysWeekly($organization) ? intdiv($unsettled * self::RESERVE_BPS + 9_999, 10_000) : $unsettled;
    }

    public function paysWeekly(Organization $organization): bool
    {
        return $organization->isVerified() && (bool) ($organization->currentPlan()?->features['weekly_payouts'] ?? false);
    }

    /**
     * Unsettled ledger total per event id.
     *
     * @return Collection<int, int>
     */
    public function unsettledByEvent(Organization $organization): Collection
    {
        $settledUpTo = Settlement::where('organization_id', $organization->id)
            ->whereNotNull('event_id')
            ->groupBy('event_id')
            ->selectRaw('event_id, max(last_ledger_entry_id) as last_id');

        return LedgerEntry::where('ledger_entries.organization_id', $organization->id)
            ->whereNotNull('ledger_entries.event_id')
            ->leftJoinSub($settledUpTo, 'settled', 'settled.event_id', '=', 'ledger_entries.event_id')
            ->where(fn ($query) => $query->whereNull('settled.last_id')->orWhereColumn('ledger_entries.id', '>', 'settled.last_id'))
            ->groupBy('ledger_entries.event_id')
            ->selectRaw('ledger_entries.event_id, sum(ledger_entries.amount) as total')
            ->pluck('total', 'event_id')
            ->map(fn ($total) => (int) $total)
            ->filter();
    }

    /**
     * Events whose payout delay has passed and that have unsettled entries.
     *
     * @return Collection<int, Event>
     */
    public function eventsDueForSettlement(): Collection
    {
        return Event::query()
            ->whereIn('status', [EventStatus::Published, EventStatus::Ended, EventStatus::Cancelled])
            ->whereExists(fn ($query) => $query->selectRaw('1')->from('ledger_entries')->whereColumn('ledger_entries.event_id', 'events.id'))
            ->with('organization')
            ->get()
            ->filter(function (Event $event) {
                $endedAt = $event->status === EventStatus::Cancelled ? $event->updated_at : ($event->ends_at ?? $event->starts_at);
                $delay = $event->organization->currentPlan()?->payout_delay_days ?? 5;

                return $endedAt !== null && $endedAt->copy()->addDays($delay)->isPast();
            })
            ->values();
    }

    /**
     * Settle an event's ledger entries since its last settlement and queue
     * the payout. Returns null when there is nothing new to settle.
     */
    public function settle(Event $event): ?Settlement
    {
        return DB::transaction(function () use ($event) {
            // Serialize with ledger writers and other settlement runs.
            Organization::whereKey($event->organization_id)->lockForUpdate()->first();

            $previous = Settlement::where('event_id', $event->id)->orderByDesc('last_ledger_entry_id')->first();
            $entries = LedgerEntry::where('event_id', $event->id)
                ->where('organization_id', $event->organization_id)
                ->where('id', '>', (int) $previous?->last_ledger_entry_id)
                ->orderBy('id')
                ->get();

            if ($entries->isEmpty()) {
                return null;
            }

            $sum = fn (LedgerEntryType $type) => (int) $entries->where('type', $type)->sum('amount');

            $settlement = Settlement::create([
                'organization_id' => $event->organization_id,
                'event_id' => $event->id,
                'last_ledger_entry_id' => $entries->last()->id,
                'period_start' => $previous?->period_end ?? $entries->first()->created_at,
                'period_end' => $entries->last()->created_at,
                'gross' => $sum(LedgerEntryType::Sale),
                'platform_fee' => -$sum(LedgerEntryType::PlatformFee),
                'gateway_fee' => -$sum(LedgerEntryType::GatewayFee),
                'vat' => -$sum(LedgerEntryType::Vat),
                'addons' => -$sum(LedgerEntryType::Addon),
                'refunds' => -$sum(LedgerEntryType::Refund),
                'adjustments' => $sum(LedgerEntryType::Adjustment),
                'net' => (int) $entries->sum('amount'),
                'status' => SettlementStatus::Pending,
            ]);

            $this->queuePayout($settlement);

            return $settlement;
        });
    }

    /**
     * Ask for the available balance now (weekly-payout plans, or money a
     * settlement could not send because no account was set up).
     */
    public function request(Organization $organization, PayoutAccount $account, int $amount, User $requestedBy): Payout
    {
        return DB::transaction(function () use ($organization, $account, $amount, $requestedBy) {
            Organization::whereKey($organization->id)->lockForUpdate()->first();

            if ($account->organization_id !== $organization->id || $account->verified_at === null) {
                throw new PayoutException(__('Choose a verified payout account.'));
            }

            if ($organization->payouts()->whereNull('settlement_id')->whereIn('status', [PayoutStatus::Pending, PayoutStatus::Processing])->exists()) {
                throw new PayoutException(__('You already have a payout request in progress.'));
            }

            $available = $this->available($organization);

            if ($amount < self::MINIMUM_PAYOUT || $amount > $available) {
                throw new PayoutException(__('You can request between :min and :max.', [
                    'min' => number_format(self::MINIMUM_PAYOUT / 100, 2),
                    'max' => number_format($available / 100, 2),
                ]));
            }

            return Payout::create([
                'organization_id' => $organization->id,
                'payout_account_id' => $account->id,
                'requested_by' => $requestedBy->id,
                'amount' => $amount,
                'status' => PayoutStatus::Pending,
            ]);
        });
    }

    /**
     * Money left the platform: book it on the ledger.
     */
    public function markPaid(Payout $payout, string $reference, User $processedBy): void
    {
        DB::transaction(function () use ($payout, $reference, $processedBy) {
            $payout = Payout::whereKey($payout->id)->lockForUpdate()->firstOrFail();

            if (! $payout->isOpen()) {
                throw new PayoutException(__('This payout is already closed.'));
            }

            if ($payout->settlement && $payout->settlement->status !== SettlementStatus::Approved) {
                throw new PayoutException(__('Approve the settlement before paying it out.'));
            }

            $payout->update(['status' => PayoutStatus::Paid, 'reference' => $reference, 'paid_at' => now(), 'processed_by' => $processedBy->id]);

            LedgerEntry::record($payout->organization, LedgerEntryType::Payout, -$payout->amount, [
                'payout_id' => $payout->id,
                'settlement_id' => $payout->settlement_id,
                'description' => __('Payout to :account', ['account' => $payout->account->display_hint ?? $payout->account->account_name]),
            ]);

            if ($payout->settlement && ! $payout->settlement->payouts()->whereIn('status', [PayoutStatus::Pending, PayoutStatus::Processing])->exists()) {
                $payout->settlement->update(['status' => SettlementStatus::Paid]);
            }
        });
    }

    public function markFailed(Payout $payout, string $reason, User $processedBy): void
    {
        if (! $payout->isOpen()) {
            throw new PayoutException(__('This payout is already closed.'));
        }

        // Nothing was booked, so the money is simply available again.
        $payout->update(['status' => PayoutStatus::Failed, 'failure_reason' => $reason, 'processed_by' => $processedBy->id]);
    }

    private function queuePayout(Settlement $settlement): void
    {
        $organization = $settlement->organization;
        $account = $organization->payoutAccounts()->whereNotNull('verified_at')->orderByDesc('is_default')->first();
        $amount = min($settlement->net, $this->available($organization));

        if ($account === null || $amount < self::MINIMUM_PAYOUT) {
            return;
        }

        $settlement->payouts()->create([
            'organization_id' => $organization->id,
            'payout_account_id' => $account->id,
            'amount' => $amount,
            'status' => PayoutStatus::Pending,
        ]);
    }

    /**
     * A manual correction by finance: a credit (positive) or debit (negative).
     * Adjustments belong to no event, so they never wait for a settlement.
     */
    public function adjust(Organization $organization, int $amount, string $reason, User $staff): LedgerEntry
    {
        if ($amount === 0) {
            throw new PayoutException(__('Enter an amount other than zero.'));
        }

        $entry = LedgerEntry::record($organization, LedgerEntryType::Adjustment, $amount, ['description' => $reason]);

        activity('payouts')->causedBy($staff)->performedOn($organization)
            ->withProperties(['ledger_entry_id' => $entry->id, 'amount' => $amount, 'reason' => $reason])
            ->log('ledger_adjusted');

        return $entry;
    }
}
