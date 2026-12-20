<?php

namespace App\Support\Billing;

use App\Enums\InvoiceStatus;
use App\Enums\PaymentGateway;
use App\Enums\SubscriptionStatus;
use App\Models\Organization;
use App\Models\Plan;
use App\Models\Subscription;
use App\Models\SubscriptionInvoice;
use App\Models\TaxRule;
use App\Models\User;
use App\Support\Payments\PaymentResult;
use Carbon\CarbonInterface;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Validation\ValidationException;

/**
 * Organizer subscriptions: plan changes with proration, invoices, payment
 * and monthly renewal.
 *
 * - Upgrades start as soon as they are paid; unused time on the old plan is credited.
 * - Downgrades (and moving to a free plan from a paid one) start at the end of the paid period.
 * - Renewals raise an invoice due in GRACE_DAYS; unpaid subscriptions fall back to Starter rates.
 */
class SubscriptionBilling
{
    public const GRACE_DAYS = 7;

    /**
     * What choosing a plan would do right now, for the billing page.
     *
     * @return array{outcome: string, amount_due: int, credit: int, effective_at: CarbonInterface|null}
     */
    public function preview(Organization $organization, Plan $plan): array
    {
        $current = $organization->activeSubscription()->with('plan')->first();

        if ($current?->plan_id === $plan->id) {
            return ['outcome' => 'current', 'amount_due' => 0, 'credit' => 0, 'effective_at' => null];
        }

        // Without a subscription the organization is already on Starter rates.
        if ($current === null && $plan->id === $organization->currentPlan()?->id
            && ! $organization->subscriptions()->where('status', SubscriptionStatus::PastDue)->exists()) {
            return ['outcome' => 'current', 'amount_due' => 0, 'credit' => 0, 'effective_at' => null];
        }

        if ($this->isDowngrade($current, $plan)) {
            return ['outcome' => PlanChange::SCHEDULED, 'amount_due' => 0, 'credit' => 0, 'effective_at' => $current->current_period_end];
        }

        if ($plan->monthly_price === 0) {
            return ['outcome' => PlanChange::ACTIVATED, 'amount_due' => 0, 'credit' => 0, 'effective_at' => now()];
        }

        $credit = $this->unusedCredit($current);
        $subtotal = max(0, $plan->monthly_price - $credit);

        return ['outcome' => PlanChange::AWAITING_PAYMENT, 'amount_due' => $subtotal + $this->vatOn($subtotal), 'credit' => $credit, 'effective_at' => null];
    }

    /**
     * Choosing the current plan cancels a scheduled switch. A downgrade waits for the paid
     * period to end, while a paid upgrade creates an invoice before activation.
     */
    public function changePlan(Organization $organization, Plan $plan, User $actor): PlanChange
    {
        if (! $plan->is_active || ! $plan->is_public || $plan->per_event_price !== null) {
            throw ValidationException::withMessages(['plan' => __('This plan cannot be chosen here.')]);
        }

        $current = $organization->activeSubscription()->with('plan')->first();

        if ($current?->plan_id === $plan->id) {
            if ($current->scheduled_plan_id === null) {
                throw ValidationException::withMessages(['plan' => __('You are already on this plan.')]);
            }

            $this->cancelScheduledChange($organization, $actor);

            return new PlanChange(PlanChange::ACTIVATED);
        }

        if ($this->isDowngrade($current, $plan)) {
            DB::transaction(function () use ($organization, $current, $plan) {
                $this->abandonPendingChanges($organization);
                $current->update(['scheduled_plan_id' => $plan->id]);
            });

            $this->log($organization, $actor, 'plan_change_scheduled', ['from' => $current->plan->slug, 'to' => $plan->slug]);

            return new PlanChange(PlanChange::SCHEDULED, effectiveAt: $current->current_period_end);
        }

        if ($plan->monthly_price === 0) {
            DB::transaction(function () use ($organization, $plan) {
                $this->abandonPendingChanges($organization);
                $this->cancelActive($organization);
                $this->startSubscription($organization, $plan, SubscriptionStatus::Active, now());
            });

            $this->log($organization, $actor, 'plan_changed', ['from' => $current?->plan->slug, 'to' => $plan->slug]);

            return new PlanChange(PlanChange::ACTIVATED, effectiveAt: now());
        }

        $credit = $this->unusedCredit($current);

        $invoice = DB::transaction(function () use ($organization, $plan, $credit) {
            $this->abandonPendingChanges($organization);
            $subscription = $this->startSubscription($organization, $plan, SubscriptionStatus::Incomplete, now());

            return $this->raiseInvoice($subscription, $plan, max(0, $plan->monthly_price - $credit), $credit, now());
        });

        $this->log($organization, $actor, 'plan_change_started', ['from' => $current?->plan->slug, 'to' => $plan->slug, 'invoice' => $invoice->number]);

        return new PlanChange(PlanChange::AWAITING_PAYMENT, invoice: $invoice);
    }

    public function cancelScheduledChange(Organization $organization, User $actor): void
    {
        $current = $organization->activeSubscription;

        if ($current?->scheduled_plan_id !== null) {
            $current->update(['scheduled_plan_id' => null]);
            $this->log($organization, $actor, 'plan_change_cancelled', ['plan' => $current->plan->slug]);
        }
    }

    /**
     * Record a verified payment. Safe to call more than once for the same payment.
     * An upgrade starts its first month on payment. For an overdue renewal,
     * renew() already set the dates, so paying late preserves the billing cycle.
     */
    public function markPaid(SubscriptionInvoice $invoice, PaymentGateway $gateway, PaymentResult $result): bool
    {
        if (! $result->succeeded()) {
            return false;
        }

        if ($result->amount !== $invoice->total) {
            Log::warning('Subscription payment amount mismatch', ['invoice' => $invoice->number, 'expected' => $invoice->total, 'paid' => $result->amount]);

            return false;
        }

        return DB::transaction(function () use ($invoice, $gateway, $result) {
            $invoice = SubscriptionInvoice::lockForUpdate()->findOrFail($invoice->id);

            if ($invoice->status === InvoiceStatus::Paid) {
                return true;
            }

            if ($invoice->status !== InvoiceStatus::Open) {
                return false;
            }

            $invoice->update([
                'status' => InvoiceStatus::Paid,
                'paid_at' => now(),
                'gateway' => $gateway,
                'gateway_reference' => $result->gatewayReference,
                'gateway_txn_id' => $result->transactionId,
            ]);

            $subscription = $invoice->subscription;

            if ($subscription->status === SubscriptionStatus::Incomplete) {
                $this->cancelActive($invoice->organization);
                $subscription->update([
                    'status' => SubscriptionStatus::Active,
                    'current_period_start' => now(),
                    'current_period_end' => now()->addMonth(),
                    'gateway' => $gateway,
                ]);
                $invoice->update(['period_start' => now(), 'period_end' => now()->addMonth()]);
            } elseif ($subscription->status === SubscriptionStatus::PastDue) {
                $subscription->update(['status' => SubscriptionStatus::Active]);
            }

            activity('billing')
                ->performedOn($invoice->organization)
                ->withProperties(['invoice' => $invoice->number, 'gateway' => $gateway->value, 'amount' => $invoice->total])
                ->log('subscription_paid');

            return true;
        });
    }

    /**
     * Roll subscriptions whose period ended into the next one, apply scheduled
     * downgrades and mark long-unpaid subscriptions past due.
     *
     * @return array{renewed: int, past_due: int}
     */
    public function renewDue(): array
    {
        $renewed = 0;

        Subscription::query()
            ->with(['plan', 'scheduledPlan', 'organization'])
            ->where('status', SubscriptionStatus::Active)
            ->where('current_period_end', '<=', now())
            ->each(function (Subscription $subscription) use (&$renewed) {
                DB::transaction(fn () => $this->renew($subscription));
                $renewed++;
            });

        $pastDue = Subscription::query()
            ->where('status', SubscriptionStatus::Active)
            ->whereHas('invoices', fn ($query) => $query->where('status', InvoiceStatus::Open)->where('due_at', '<', now()))
            ->update(['status' => SubscriptionStatus::PastDue]);

        return ['renewed' => $renewed, 'past_due' => $pastDue];
    }

    /**
     * Start the next period at the previous end date so a delayed renewal job cannot shift
     * the billing cycle. Apply any scheduled plan before invoicing.
     */
    private function renew(Subscription $subscription): void
    {
        $periodStart = $subscription->current_period_end;

        if ($subscription->scheduledPlan !== null) {
            $subscription->update(['status' => SubscriptionStatus::Cancelled, 'cancelled_at' => $periodStart]);
            $next = $this->startSubscription($subscription->organization, $subscription->scheduledPlan, SubscriptionStatus::Active, $periodStart);
        } else {
            $subscription->update(['current_period_start' => $periodStart, 'current_period_end' => $periodStart->copy()->addMonth()]);
            $next = $subscription;
        }

        if ($next->plan->monthly_price > 0) {
            $this->raiseInvoice($next, $next->plan, $next->plan->monthly_price, 0, now()->addDays(self::GRACE_DAYS));
        }
    }

    private function isDowngrade(?Subscription $current, Plan $plan): bool
    {
        return $current !== null
            && $current->plan->monthly_price > 0
            && $plan->monthly_price < $current->plan->monthly_price
            && $current->current_period_end?->isFuture();
    }

    /**
     * Value of the unused part of the current paid period, in paisa.
     */
    private function unusedCredit(?Subscription $current): int
    {
        if ($current === null || $current->plan->monthly_price === 0 || ! $current->current_period_end?->isFuture()) {
            return 0;
        }

        $total = $current->current_period_start->diffInSeconds($current->current_period_end);
        $remaining = now()->diffInSeconds($current->current_period_end);

        return $total > 0 ? intdiv($current->plan->monthly_price * (int) $remaining, (int) $total) : 0;
    }

    private function startSubscription(Organization $organization, Plan $plan, SubscriptionStatus $status, CarbonInterface $start): Subscription
    {
        return $organization->subscriptions()->create([
            'plan_id' => $plan->id,
            'status' => $status,
            'current_period_start' => $start,
            'current_period_end' => $start->copy()->addMonth(),
        ]);
    }

    /**
     * The caller has already deducted any unused plan credit from the subtotal. Show the
     * credit separately and calculate VAT on the reduced amount.
     */
    private function raiseInvoice(Subscription $subscription, Plan $plan, int $subtotal, int $credit, CarbonInterface $dueAt): SubscriptionInvoice
    {
        $vat = $this->vatOn($subtotal);

        return $subscription->invoices()->create([
            'number' => SubscriptionInvoice::nextNumber(),
            'organization_id' => $subscription->organization_id,
            'plan_id' => $plan->id,
            'description' => __(':plan plan, :start – :end', [
                'plan' => $plan->name,
                'start' => $subscription->current_period_start->format('j M Y'),
                'end' => $subscription->current_period_end->format('j M Y'),
            ], 'en'),
            'subtotal' => $subtotal,
            'credit' => $credit,
            'vat' => $vat,
            'total' => $subtotal + $vat,
            'status' => InvoiceStatus::Open,
            'period_start' => $subscription->current_period_start,
            'period_end' => $subscription->current_period_end,
            'due_at' => $dueAt,
        ]);
    }

    /**
     * Drop unpaid upgrades and scheduled downgrades before a new choice.
     */
    private function abandonPendingChanges(Organization $organization): void
    {
        $organization->subscriptions()->where('status', SubscriptionStatus::Incomplete)
            ->update(['status' => SubscriptionStatus::Cancelled, 'cancelled_at' => now()]);

        SubscriptionInvoice::where('organization_id', $organization->id)
            ->where('status', InvoiceStatus::Open)
            ->whereHas('subscription', fn ($query) => $query->where('status', SubscriptionStatus::Cancelled))
            ->update(['status' => InvoiceStatus::Void]);

        $organization->subscriptions()->whereNotNull('scheduled_plan_id')->update(['scheduled_plan_id' => null]);
    }

    private function cancelActive(Organization $organization): void
    {
        $organization->subscriptions()
            ->whereIn('status', [SubscriptionStatus::Active, SubscriptionStatus::PastDue])
            ->update(['status' => SubscriptionStatus::Cancelled, 'cancelled_at' => now(), 'scheduled_plan_id' => null]);

        SubscriptionInvoice::where('organization_id', $organization->id)
            ->where('status', InvoiceStatus::Open)
            ->whereHas('subscription', fn ($query) => $query->where('status', SubscriptionStatus::Cancelled))
            ->update(['status' => InvoiceStatus::Void]);
    }

    private function vatOn(int $amount): int
    {
        return FeeCalculator::applyBps($amount, TaxRule::vatBps());
    }

    /**
     * @param  array<string, mixed>  $properties
     */
    private function log(Organization $organization, User $actor, string $event, array $properties): void
    {
        activity('billing')->causedBy($actor)->performedOn($organization)->withProperties($properties)->log($event);
    }
}
