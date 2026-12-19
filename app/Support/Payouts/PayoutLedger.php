<?php

namespace App\Support\Payouts;

use App\Enums\LedgerEntryType;
use App\Models\Event;
use App\Models\LedgerEntry;
use App\Models\Organization;
use App\Models\Settlement;
use App\Models\User;
use Illuminate\Support\Collection;

/**
 * What an organizer is owed. Money from an event is held until the event
 * ends; after that it can be paid out (see EventPayouts).
 */
class PayoutLedger
{
    /**
     * balance: everything owed. held: from events still to come. in_payout:
     * requested (for a finished or a cancelled event), waiting for an admin. available: the rest.
     *
     * @return array{balance: int, held: int, in_payout: int, available: int}
     */
    public function summary(Organization $organization): array
    {
        $balance = $organization->balance();
        $due = $this->unsettledByEvent($organization)->filter(fn (int $amount) => $amount > 0);
        $ended = Event::withTrashed()->whereKey($due->keys())->payable()->pluck('id');
        $requested = $organization->payouts()->open()->whereNotNull('event_id')->pluck('event_id');

        $held = (int) $due->except($ended->merge($requested)->all())->sum();
        $inPayout = (int) $due->only($requested->all())->sum();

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
     * Balance that belongs to no event waiting for its payout: adjustments by
     * finance, and refunds made after an event was already paid out. It goes
     * into the next payout, whichever event that is.
     */
    public function carriedOver(Event $event): int
    {
        $unsettled = $this->unsettledByEvent($event->organization);
        $others = (int) $unsettled->except([$event->id])->filter(fn (int $amount) => $amount > 0)->sum();

        return $event->organization->balance() - (int) $unsettled->get($event->id, 0) - $others;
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
     * A manual correction by finance: a credit (positive) or debit (negative).
     * Adjustments belong to no event, so they go into the next payout.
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
