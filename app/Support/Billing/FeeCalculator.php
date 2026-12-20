<?php

namespace App\Support\Billing;

use App\Enums\FeeMode;
use App\Models\Addon;
use App\Models\GatewayFeeRule;
use App\Models\Plan;
use App\Models\TaxRule;
use Illuminate\Support\Collection;
use InvalidArgumentException;

/**
 * The single source of truth for platform fees (docs/PRODUCT.md, "Fee formula").
 *
 * Pure: every rate comes in through the constructor, so the same inputs always
 * give the same breakdown. Use fromDatabase() for the rules currently in force.
 */
class FeeCalculator
{
    /**
     * Assumed checkout mix when the organizer has not given one (share in %).
     */
    public const DEFAULT_PAYMENT_MIX = ['bkash' => 60, 'mobile_banking' => 15, 'card_local' => 15, 'card_international' => 10];

    /** @var Collection<string, GatewayFeeRule> */
    private Collection $gatewayRules;

    /** @var Collection<string, Addon> */
    private Collection $addons;

    /**
     * @param  iterable<GatewayFeeRule>  $gatewayRules
     * @param  iterable<Addon>  $addons
     * @param  bool  $gatewayOnTicketPrice  false for events published while buyers paid the gateway rate on the service charge too
     */
    public function __construct(iterable $gatewayRules, iterable $addons, private int $vatBps, private bool $gatewayOnTicketPrice = true)
    {
        $this->gatewayRules = collect($gatewayRules)->keyBy('method');
        $this->addons = collect($addons)->keyBy('slug');
    }

    public static function fromDatabase(): self
    {
        return new self(
            GatewayFeeRule::where('is_active', true)->get(),
            Addon::active()->get(),
            TaxRule::vatBps(),
        );
    }

    /**
     * Choose the commission tier once for the event, then price each ticket type. VAT
     * applies to commission and add-ons. The organizer also pays the gateway and commission
     * fees when absorbing them.
     */
    public function calculate(FeeQuote $quote): FeeBreakdown
    {
        $plan = $quote->plan;
        $attendees = $quote->attendees();
        $rateBps = $plan->commissionBpsFor($attendees);
        $paymentMix = $this->normalizeMix($quote->paymentMix ?: self::DEFAULT_PAYMENT_MIX);

        $lines = array_map(
            fn (TicketLine $ticket) => $this->priceTicket($ticket, $plan, $rateBps, $quote->feeMode, $paymentMix),
            $quote->tickets,
        );

        $gross = $this->sumLines($lines, fn (TicketFees $line) => $line->ticket->price);
        $commission = $this->sumLines($lines, fn (TicketFees $line) => $line->commissionPerTicket);
        $gatewayFee = $this->sumLines($lines, fn (TicketFees $line) => $line->gatewayPerTicket);
        $buyerTotal = $this->sumLines($lines, fn (TicketFees $line) => $line->buyerPrice);

        $addonLines = $this->priceAddons($quote->addons);
        $addonTotal = array_sum(array_column($addonLines, 'total'));

        $vat = self::applyBps($commission + $addonTotal, $this->vatBps);
        $deductedFees = $quote->feeMode === FeeMode::Absorb ? $commission + $gatewayFee : 0;

        return new FeeBreakdown(
            planSlug: $plan->slug,
            feeMode: $quote->feeMode,
            attendees: $attendees,
            rateBps: $rateBps,
            perTicketFixed: $plan->per_ticket_fixed,
            perTicketCap: $plan->per_ticket_cap,
            vatBps: $this->vatBps,
            lines: $lines,
            addonLines: $addonLines,
            gross: $gross,
            commission: $commission,
            gatewayFee: $gatewayFee,
            addons: $addonTotal,
            vat: $vat,
            buyerTotal: $buyerTotal,
            payout: $gross - $deductedFees - $addonTotal - $vat,
        );
    }

    /**
     * Rank plans by what the organizer keeps for this event after paying for the plan
     * (one month of subscription, or the pay-per-event price). Best first.
     *
     * @param  iterable<Plan>  $plans
     * @return list<array{plan: Plan, breakdown: FeeBreakdown, plan_cost: int, net: int}>
     */
    public function comparePlans(FeeQuote $quote, iterable $plans): array
    {
        $ranking = collect($plans)->map(function (Plan $plan) use ($quote) {
            $breakdown = $this->calculate($quote->withPlan($plan));
            $planCost = $plan->per_event_price ?? $plan->monthly_price;

            return ['plan' => $plan, 'breakdown' => $breakdown, 'plan_cost' => $planCost, 'net' => $breakdown->payout - $planCost];
        });

        return $ranking->sortBy([['net', 'desc'], [fn (array $row) => $row['plan']->sort_order, 'asc']])->values()->all();
    }

    /**
     * Basis points of an amount, rounded half up to the paisa.
     */
    public static function applyBps(int $amount, int $bps): int
    {
        return intdiv($amount * $bps + 5000, 10000);
    }

    /**
     * Free tickets carry no fees. When the buyer pays the fees, round the final price up to
     * whole taka and include the difference in the service charge.
     *
     * @param  array<string, int>  $paymentMix
     */
    private function priceTicket(TicketLine $ticket, Plan $plan, int $rateBps, FeeMode $feeMode, array $paymentMix): TicketFees
    {
        if ($ticket->isFree()) {
            return new TicketFees($ticket, 0, 0, 0);
        }

        $commission = self::applyBps($ticket->price, $rateBps) + $plan->per_ticket_fixed;

        if ($plan->per_ticket_cap !== null) {
            $commission = min($commission, $plan->per_ticket_cap);
        }

        if ($feeMode === FeeMode::Absorb) {
            return new TicketFees($ticket, $commission, $this->gatewayFee($ticket->price, $paymentMix), $ticket->price);
        }

        $charged = $ticket->price + $commission;
        $gateway = $this->gatewayFee($this->gatewayOnTicketPrice ? $ticket->price : $charged, $paymentMix);
        $buyerPrice = $charged + $gateway;

        // Buyers see whole-taka prices; the rounding (under ৳1) goes to the platform fee.
        $rounded = (int) ceil($buyerPrice / 100) * 100;

        return new TicketFees($ticket, $commission + ($rounded - $buyerPrice), $gateway, $rounded, $rounded - $buyerPrice, $this->gatewayBps($paymentMix));
    }

    /**
     * Gateway fee for charging an amount, weighted by the payment mix.
     *
     * @param  array<string, int>  $paymentMix
     */
    private function gatewayFee(int $amount, array $paymentMix): int
    {
        $totalShare = array_sum($paymentMix);
        $weighted = 0;

        foreach ($paymentMix as $method => $share) {
            $weighted += $this->gatewayRules[$method]->feeFor($amount) * $share;
        }

        return intdiv($weighted * 2 + $totalShare, $totalShare * 2);
    }

    /**
     * The gateway rate as one share of the ticket price, or null when it is not that
     * simple: methods with different rates, fixed fees, or a fee on the service charge.
     *
     * @param  array<string, int>  $paymentMix
     */
    private function gatewayBps(array $paymentMix): ?int
    {
        $rules = $this->gatewayRules->only(array_keys($paymentMix));

        return $this->gatewayOnTicketPrice && $rules->every(fn (GatewayFeeRule $rule) => $rule->fixed === 0 && $rule->percent_bps === $rules->first()->percent_bps)
            ? $rules->first()->percent_bps
            : null;
    }

    /**
     * Ignore methods with no positive share. Every remaining method needs a fee rule, and
     * at least one method must contribute to the estimate.
     *
     * @param  array<string, int>  $paymentMix
     * @return array<string, int>
     */
    private function normalizeMix(array $paymentMix): array
    {
        $paymentMix = array_filter($paymentMix, fn (int $share) => $share > 0);

        foreach (array_keys($paymentMix) as $method) {
            if (! $this->gatewayRules->has($method)) {
                throw new InvalidArgumentException("Unknown payment method [{$method}].");
            }
        }

        if ($paymentMix === []) {
            throw new InvalidArgumentException('The payment mix needs at least one method with a share.');
        }

        return $paymentMix;
    }

    /**
     * @param  array<string, int>  $quantities
     * @return list<array{slug: string, name: string, quantity: int, total: int}>
     */
    private function priceAddons(array $quantities): array
    {
        $lines = [];

        foreach ($quantities as $slug => $quantity) {
            $addon = $this->addons->get($slug) ?? throw new InvalidArgumentException("Unknown add-on [{$slug}].");

            if ($quantity > 0) {
                $lines[] = ['slug' => $slug, 'name' => $addon->name, 'quantity' => $quantity, 'total' => $addon->totalFor($quantity)];
            }
        }

        return $lines;
    }

    /**
     * @param  list<TicketFees>  $lines
     * @param  callable(TicketFees): int  $perTicket
     */
    private function sumLines(array $lines, callable $perTicket): int
    {
        return array_sum(array_map(fn (TicketFees $line) => $perTicket($line) * $line->ticket->quantity, $lines));
    }
}
