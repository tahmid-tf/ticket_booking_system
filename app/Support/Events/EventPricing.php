<?php

namespace App\Support\Events;

use App\Enums\PaymentGateway;
use App\Models\Event;
use App\Models\GatewayFeeRule;
use App\Models\Plan;
use App\Models\PlanCommissionTier;
use App\Models\PlatformSetting;
use App\Models\TaxRule;
use App\Models\TicketType;
use App\Support\Billing\FeeBreakdown;
use App\Support\Billing\FeeCalculator;
use App\Support\Billing\FeeQuote;
use App\Support\Billing\OrganizationFees;
use App\Support\Billing\TicketFees;
use App\Support\Billing\TicketLine;
use Illuminate\Support\Collection;

/**
 * Calculate what buyers pay, including fees. Drafts use current rates. Published events use
 * their saved fee_snapshot until an explicit fee update replaces it.
 */
class EventPricing
{
    private ?int $vatBps = null;

    /**
     * Buyer price per ticket type id.
     *
     * @return array<int, int>
     */
    public function buyerPrices(Event $event): array
    {
        return array_map(fn (TicketFees $fees) => $fees->buyerPrice, $this->ticketFees($event));
    }

    /**
     * What makes up the buyer price, per ticket type id.
     *
     * @return array<int, TicketFees>
     */
    public function ticketFees(Event $event): array
    {
        $types = $event->relationLoaded('ticketTypes') ? $event->ticketTypes : $event->ticketTypes()->get();

        if ($types->isEmpty()) {
            return [];
        }

        $lines = $types->map(fn (TicketType $type) => new TicketLine($type->name, $type->price, max(1, $type->quantity)))->values()->all();
        $breakdown = $this->breakdown($event, $lines);

        if ($breakdown === null) {
            return $types->values()->mapWithKeys(fn (TicketType $type, int $index) => [$type->id => new TicketFees($lines[$index], 0, 0, $type->price)])->all();
        }

        return $types->values()->mapWithKeys(fn (TicketType $type, int $index) => [$type->id => $breakdown->lines[$index]])->all();
    }

    /**
     * Fees for some tickets of this event. The commission tier always follows the
     * event's full capacity, so a buyer's price never depends on their basket size.
     * Null when the event has no plan (nothing to charge).
     *
     * @param  list<TicketLine>  $lines
     */
    public function breakdown(Event $event, array $lines): ?FeeBreakdown
    {
        [$calculator, $paymentMix, $plan] = $this->ratesFor($event);

        if ($plan === null || $lines === []) {
            return null;
        }

        $capacity = (int) ($event->relationLoaded('ticketTypes') ? $event->ticketTypes : $event->ticketTypes()->get())->sum('quantity');

        return $calculator->calculate(new FeeQuote($plan, $lines, $event->fee_mode, $paymentMix, expectedAttendees: max(1, $capacity)));
    }

    /**
     * Rebuild pricing rules from the event's saved rates when available. The platform VAT
     * switch still applies even when the snapshot includes a VAT rate.
     *
     * @return array{FeeCalculator, array<string, int>, Plan|null}
     */
    private function ratesFor(Event $event): array
    {
        $snapshot = $event->fee_snapshot;

        if (is_array($snapshot) && isset($snapshot['commission_bps'])) {
            $rules = collect($snapshot['gateway_rules'] ?? [])->map(fn (array $rule) => new GatewayFeeRule([
                'gateway' => PaymentGateway::from($rule['gateway']),
                'method' => $rule['method'],
                'percent_bps' => $rule['percent_bps'],
                'fixed' => $rule['fixed'],
                'is_active' => true,
            ]));

            return [...$this->calculator($rules, PlatformSetting::vatEnabled() ? (int) ($snapshot['vat_bps'] ?? 0) : 0, (bool) ($snapshot['gateway_on_ticket_price'] ?? false)), $this->planFromSnapshot($snapshot)];
        }

        // Drafts price with the organization's fees as they are today.
        $organization = $event->organization;
        $vatBps = $this->vatBps ??= TaxRule::vatBps();
        $plan = $event->plan ?? $organization->currentPlan();

        return [...$this->calculator(collect([OrganizationFees::gatewayRule($organization)]), $vatBps), $plan === null ? null : OrganizationFees::pricingPlan($organization, $plan)];
    }

    /**
     * A calculator plus the default checkout mix limited to the methods that have
     * a fee rule. With no rules at all, gateway fees are taken as zero.
     *
     * @param  Collection<int, GatewayFeeRule>  $rules
     * @return array{FeeCalculator, array<string, int>}
     */
    private function calculator(Collection $rules, int $vatBps, bool $gatewayOnTicketPrice = true): array
    {
        if ($rules->isEmpty()) {
            $rules = collect([new GatewayFeeRule(['gateway' => PaymentGateway::Bkash, 'method' => 'none', 'percent_bps' => 0, 'fixed' => 0, 'is_active' => true])]);
        }

        $methods = $rules->pluck('method')->all();
        $paymentMix = array_intersect_key(FeeCalculator::DEFAULT_PAYMENT_MIX, array_flip($methods)) ?: [$methods[0] => 100];

        return [new FeeCalculator($rules, [], $vatBps, $gatewayOnTicketPrice), $paymentMix];
    }

    /**
     * @param  array<string, mixed>  $snapshot
     */
    private function planFromSnapshot(array $snapshot): Plan
    {
        $plan = new Plan([
            'slug' => $snapshot['plan'],
            'commission_bps' => $snapshot['commission_bps'],
            'per_ticket_fixed' => $snapshot['per_ticket_fixed'],
            'per_ticket_cap' => $snapshot['per_ticket_cap'],
            'per_event_price' => $snapshot['per_event_price'] ?? null,
        ]);

        return $plan->setRelation('commissionTiers', collect($snapshot['tiers'] ?? [])->map(fn (array $tier) => new PlanCommissionTier($tier)));
    }
}
