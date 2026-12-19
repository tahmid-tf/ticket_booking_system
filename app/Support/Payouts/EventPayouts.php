<?php

namespace App\Support\Payouts;

use App\Enums\EventPayoutState;
use App\Enums\LedgerEntryType;
use App\Enums\OrganizationRole;
use App\Enums\PayoutStatus;
use App\Enums\SettlementStatus;
use App\Models\Event;
use App\Models\LedgerEntry;
use App\Models\Organization;
use App\Models\Payout;
use App\Models\PayoutAccount;
use App\Models\Settlement;
use App\Models\User;
use App\Notifications\PayoutPaidNotification;
use App\Notifications\PayoutRejectedNotification;
use App\Notifications\PayoutRequestedNotification;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Notification;

/**
 * Paying organizers after their events: the organizer asks, an admin reviews
 * the calculation and either pays (with a transaction copy) or rejects (with
 * remarks). An admin can also pay without being asked.
 *
 * Every step locks the organization row first, like the ledger does, so two
 * people can never pay the same event twice.
 */
class EventPayouts
{
    public const FINANCE_ROLES = ['super_admin', 'admin', 'finance'];

    public function __construct(private PayoutCalculator $calculator) {}

    public function request(Event $event, PayoutAccount $account, User $requester, ?string $note = null): Payout
    {
        $payout = DB::transaction(function () use ($event, $account, $requester, $note) {
            $organization = $this->lock($event);
            $event = $this->payableEvent($event);

            if (! $organization->isVerified()) {
                throw new PayoutException(__('We are still checking your documents. You can request payouts once your organization is verified.'));
            }

            if ($account->organization_id !== $organization->id) {
                throw new PayoutException(__('Choose one of your payout accounts.'));
            }

            if ($event->payouts()->open()->exists()) {
                throw new PayoutException(__('You already requested the payout for this event.'));
            }

            return Payout::create([
                'organization_id' => $organization->id,
                'event_id' => $event->id,
                'payout_account_id' => $account->id,
                'requested_by' => $requester->id,
                'amount' => $this->amountDue($event)->payable(),
                'status' => PayoutStatus::Pending,
                'request_note' => $note,
            ]);
        });

        Notification::send($this->financeStaff(), new PayoutRequestedNotification($payout));

        return $payout;
    }

    /**
     * Records that an admin sent the money. The event's ledger entries are
     * settled, the payment is booked and the organizer gets the transaction copy.
     *
     * $reviewed is the fingerprint() the admin saw. When anything changed since
     * (a refund, an adjustment, a new account), nothing is recorded.
     */
    public function pay(Event $event, User $admin, string $reviewed, string $reference, UploadedFile $proof, ?string $remarks = null): Payout
    {
        $payout = DB::transaction(function () use ($event, $admin, $reviewed, $reference, $proof, $remarks) {
            $organization = $this->lock($event);
            $event = $this->payableEvent($event);
            $breakdown = $this->amountDue($event);

            if ($this->fingerprint($event, $breakdown) !== $reviewed) {
                throw new PayoutException(__('The figures or the payout account changed while you were reviewing. Check the new amount before you pay.'));
            }

            $payout = $event->payouts()->open()->lockForUpdate()->latest('id')->first()
                ?? new Payout(['organization_id' => $organization->id, 'event_id' => $event->id, 'payout_account_id' => $this->accountFor($event)?->id]);
            $settlement = $this->settle($event, $breakdown, $admin);

            $payout->fill([
                'settlement_id' => $settlement->id,
                'processed_by' => $admin->id,
                'amount' => $breakdown->payable(),
                'status' => PayoutStatus::Paid,
                'reference' => $reference,
                'remarks' => $remarks,
                'paid_at' => now(),
            ])->save();

            // No event on this entry: the event is settled, and this clears the organization's balance.
            LedgerEntry::record($organization, LedgerEntryType::Payout, -$payout->amount, [
                'payout_id' => $payout->id,
                'settlement_id' => $settlement->id,
                'description' => __('Payout for :event', ['event' => $event->title]),
            ]);

            // Paying to an account is the check that it is right.
            if ($payout->account !== null && $payout->account->verified_at === null) {
                $payout->account->update(['verified_at' => now()]);
            }

            $payout->addMedia($proof)
                ->usingFileName('transaction-copy.'.strtolower($proof->guessExtension() ?? $proof->getClientOriginalExtension()))
                ->toMediaCollection(Payout::PROOF);

            return $payout;
        });

        Notification::send($this->organizationFinance($payout->organization), new PayoutPaidNotification($payout));

        return $payout;
    }

    /**
     * Turns a request down. Nothing is booked, so the organizer can ask again.
     */
    public function reject(Payout $payout, User $admin, string $remarks): Payout
    {
        $payout = DB::transaction(function () use ($payout, $admin, $remarks) {
            $payout = Payout::whereKey($payout->id)->lockForUpdate()->firstOrFail();

            if (! $payout->isOpen()) {
                throw new PayoutException(__('This request was already answered.'));
            }

            $payout->update(['status' => PayoutStatus::Rejected, 'remarks' => $remarks, 'processed_by' => $admin->id, 'rejected_at' => now()]);

            return $payout;
        });

        Notification::send($this->organizationFinance($payout->organization), new PayoutRejectedNotification($payout));

        return $payout;
    }

    /**
     * Where the money goes: the account on the request, or the organization's default.
     */
    public function accountFor(Event $event): ?PayoutAccount
    {
        return $event->payouts()->open()->latest('id')->first()?->account
            ?? $event->organization->payoutAccounts()->orderByDesc('is_default')->latest('id')->first();
    }

    public function fingerprint(Event $event, PayoutBreakdown $breakdown): string
    {
        return $breakdown->fingerprint().':'.($this->accountFor($event)?->id ?? 'none');
    }

    public function state(Event $event, PayoutBreakdown $breakdown): EventPayoutState
    {
        $latest = $event->latestPayout;

        return match (true) {
            (bool) $latest?->isOpen() => EventPayoutState::Requested,
            $breakdown->net > 0 && $latest?->status === PayoutStatus::Rejected => EventPayoutState::Rejected,
            $breakdown->net > 0 => EventPayoutState::NotRequested,
            $event->payouts()->where('status', PayoutStatus::Paid)->exists() => EventPayoutState::Paid,
            default => EventPayoutState::NothingDue,
        };
    }

    /**
     * Finished events with a payout on record or money on the ledger, filtered by state.
     *
     * @return Builder<Event>
     */
    public static function events(?EventPayoutState $state = null): Builder
    {
        $due = '(select coalesce(sum(l.amount), 0) from ledger_entries l where l.event_id = events.id and l.id > coalesce((select max(s.last_ledger_entry_id) from settlements s where s.event_id = events.id), 0)) > 0';
        $latest = '(select p.status from payouts p where p.event_id = events.id order by p.id desc limit 1)';
        $open = [PayoutStatus::Pending->value, PayoutStatus::Processing->value];

        $query = Event::query()
            ->withTrashed()
            ->where(fn (Builder $query) => $query
                ->whereHas('payouts')
                ->orWhere(fn (Builder $query) => $query->payable()->whereExists(fn ($entries) => $entries->selectRaw('1')->from('ledger_entries')->whereColumn('ledger_entries.event_id', 'events.id'))));

        return match ($state) {
            null => $query,
            EventPayoutState::Requested => $query->whereHas('payouts', fn (Builder $payouts) => $payouts->whereIn('status', $open)),
            EventPayoutState::Rejected => $query->whereRaw($due)->whereRaw("{$latest} = ?", [PayoutStatus::Rejected->value]),
            EventPayoutState::NotRequested => $query->whereRaw($due)->whereRaw("coalesce({$latest}, ?) not in (?, ?, ?)", [PayoutStatus::Paid->value, PayoutStatus::Rejected->value, ...$open]),
            EventPayoutState::Paid => $query->whereHas('payouts', fn (Builder $payouts) => $payouts->where('status', PayoutStatus::Paid)),
            EventPayoutState::NothingDue => $query->whereRaw("not {$due}")->whereDoesntHave('payouts'),
        };
    }

    private function lock(Event $event): Organization
    {
        return Organization::withTrashed()->whereKey($event->organization_id)->lockForUpdate()->firstOrFail();
    }

    /**
     * The event as it is now, if its money can be paid out.
     */
    private function payableEvent(Event $event): Event
    {
        $event = Event::withTrashed()->findOrFail($event->id);

        if (! $event->isPayable()) {
            throw new PayoutException(__('Payouts open once the event has ended.'));
        }

        return $event;
    }

    private function amountDue(Event $event): PayoutBreakdown
    {
        $breakdown = $this->calculator->forEvent($event);

        if ($breakdown->net <= 0 || $breakdown->payable() <= 0) {
            throw new PayoutException(__('There is no money to pay out for this event.'));
        }

        return $breakdown;
    }

    private function settle(Event $event, PayoutBreakdown $breakdown, User $admin): Settlement
    {
        $previous = Settlement::where('event_id', $event->id)->orderByDesc('last_ledger_entry_id')->first();
        $first = LedgerEntry::where('event_id', $event->id)->where('id', '>', (int) $previous?->last_ledger_entry_id)->oldest('id')->value('created_at');

        return Settlement::create([
            'organization_id' => $event->organization_id,
            'event_id' => $event->id,
            'last_ledger_entry_id' => $breakdown->lastEntryId,
            'period_start' => $previous?->period_end ?? $first,
            'period_end' => LedgerEntry::whereKey($breakdown->lastEntryId)->value('created_at'),
            'gross' => $breakdown->sales,
            'platform_fee' => $breakdown->absorbedServiceCharge,
            'gateway_fee' => $breakdown->absorbedGatewayFee,
            'vat' => $breakdown->vat,
            'addons' => $breakdown->addons,
            'refunds' => $breakdown->refunds,
            'adjustments' => $breakdown->adjustments,
            'net' => $breakdown->net,
            'status' => SettlementStatus::Paid,
            'approved_by' => $admin->id,
            'approved_at' => now(),
        ]);
    }

    /**
     * @return Collection<int, User>
     */
    private function financeStaff(): Collection
    {
        return User::whereNotNull('email')->whereHas('roles', fn (Builder $roles) => $roles->whereIn('name', self::FINANCE_ROLES))->get();
    }

    /**
     * @return Collection<int, User>
     */
    private function organizationFinance(Organization $organization): Collection
    {
        return $organization->members()
            ->whereNotNull('users.email')
            ->wherePivotIn('role', [OrganizationRole::Owner->value, OrganizationRole::Finance->value])
            ->get();
    }
}
