<?php

namespace Tests\Feature\Billing;

use App\Enums\AddonPricing;
use App\Enums\FeeMode;
use App\Enums\PaymentGateway;
use App\Models\Addon;
use App\Models\GatewayFeeRule;
use App\Models\Plan;
use App\Models\PlanCommissionTier;
use App\Support\Billing\FeeCalculator;
use App\Support\Billing\FeeQuote;
use App\Support\Billing\TicketLine;
use InvalidArgumentException;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

/**
 * Rates used throughout: Starter 6% + ৳10 (cap ৳300) with volume tiers,
 * bKash 1.5%, international card 3%, VAT 15%. Amounts in paisa.
 */
class FeeCalculatorTest extends TestCase
{
    private const BKASH_ONLY = ['bkash' => 100];

    public function test_pass_on_adds_fees_to_the_price_and_rounds_up_to_whole_taka(): void
    {
        $breakdown = $this->calculator()->calculate($this->quote([new TicketLine('General', 100000, 1)]));

        $line = $breakdown->lines[0];
        $this->assertSame(1500, $line->gatewayPerTicket);
        $this->assertSame(108500, $line->buyerPrice);
        $this->assertSame(7000, $line->commissionPerTicket);
        $this->assertSame(1050, $breakdown->vat);
        $this->assertSame(98950, $breakdown->payout);
    }

    /**
     * @return array<string, array{int, int, int, int}>
     */
    public static function flatRatePrices(): array
    {
        return [
            '৳500 rounds 562.50 up' => [50000, 1250, 50, 56300],
            '৳1,000 needs no rounding' => [100000, 2500, 0, 107500],
        ];
    }

    #[DataProvider('flatRatePrices')]
    public function test_buyers_pay_the_gateway_rate_on_the_price_plus_a_flat_service_charge(int $price, int $gateway, int $rounding, int $buyerPrice): void
    {
        $rule = new GatewayFeeRule(['gateway' => PaymentGateway::Eps, 'method' => 'bkash', 'percent_bps' => 250, 'fixed' => 0]);
        $plan = $this->pro(['commission_bps' => 0, 'per_ticket_fixed' => 5000, 'per_ticket_cap' => null]);

        $line = (new FeeCalculator([$rule], [], 1500))->calculate(new FeeQuote($plan, [new TicketLine('Normal', $price, 1)], paymentMix: self::BKASH_ONLY))->lines[0];

        $this->assertSame($gateway, $line->gatewayPerTicket);
        $this->assertSame(250, $line->gatewayBps);
        $this->assertSame($rounding, $line->roundingPerTicket);
        $this->assertSame(5000 + $rounding, $line->commissionPerTicket);
        $this->assertSame($buyerPrice, $line->buyerPrice);
    }

    public function test_one_gateway_rate_is_not_claimed_when_methods_differ(): void
    {
        $quote = $this->quote([new TicketLine('General', 100000, 1)], paymentMix: ['bkash' => 1, 'card_international' => 1]);

        $this->assertNull($this->calculator()->calculate($quote)->lines[0]->gatewayBps);
    }

    public function test_absorb_keeps_the_face_value_and_deducts_fees_from_the_payout(): void
    {
        $breakdown = $this->calculator()->calculate($this->quote([new TicketLine('General', 100000, 1)], FeeMode::Absorb));

        $this->assertSame(100000, $breakdown->lines[0]->buyerPrice);
        $this->assertSame(7000, $breakdown->commission);
        $this->assertSame(1500, $breakdown->gatewayFee);
        $this->assertSame(1050, $breakdown->vat);
        $this->assertSame(90450, $breakdown->payout);
        $this->assertSame(955, $breakdown->effectiveBps());
    }

    public function test_totals_multiply_per_ticket_fees_by_quantity(): void
    {
        $breakdown = $this->calculator()->calculate($this->quote([new TicketLine('General', 100000, 3)], FeeMode::Absorb));

        $this->assertSame(300000, $breakdown->gross);
        $this->assertSame(21000, $breakdown->commission);
        $this->assertSame(4500, $breakdown->gatewayFee);
        $this->assertSame(300000, $breakdown->buyerTotal);
    }

    /**
     * @return array<string, array{int}>
     */
    public static function awkwardPrices(): array
    {
        return ['৳1' => [100], '৳99' => [9900], '৳333.33' => [33333], '৳1,499' => [149900], '৳25,000' => [2500000]];
    }

    #[DataProvider('awkwardPrices')]
    public function test_pass_on_buyer_prices_are_always_whole_taka(int $price): void
    {
        $breakdown = $this->calculator()->calculate($this->quote([new TicketLine('Ticket', $price, 1)]));

        $this->assertSame(0, $breakdown->lines[0]->buyerPrice % 100);
        $this->assertSame($breakdown->lines[0]->buyerPrice, $price + $breakdown->commission + $breakdown->gatewayFee);
    }

    public function test_free_tickets_carry_no_fees(): void
    {
        $breakdown = $this->calculator()->calculate($this->quote([new TicketLine('RSVP', 0, 200)]));

        $this->assertSame(0, $breakdown->commission);
        $this->assertSame(0, $breakdown->gatewayFee);
        $this->assertSame(0, $breakdown->buyerTotal);
        $this->assertSame(0, $breakdown->vat);
        $this->assertSame(0, $breakdown->payout);
        $this->assertSame(0, $breakdown->effectiveBps());
    }

    public function test_free_and_paid_tickets_mix_without_charging_the_free_ones(): void
    {
        $breakdown = $this->calculator()->calculate($this->quote([new TicketLine('RSVP', 0, 50), new TicketLine('VIP', 100000, 1)], FeeMode::Absorb));

        $this->assertSame(0, $breakdown->lines[0]->commissionPerTicket);
        $this->assertSame(7000, $breakdown->commission);
        $this->assertSame(51, $breakdown->attendees);
    }

    public function test_the_per_ticket_cap_limits_the_fee_on_expensive_tickets(): void
    {
        $breakdown = $this->calculator()->calculate($this->quote([new TicketLine('Platinum', 1000000, 1)], FeeMode::Absorb));

        $this->assertSame(30000, $breakdown->lines[0]->commissionPerTicket);
    }

    public function test_tickets_just_below_the_cap_pay_the_full_fee(): void
    {
        // 6% of ৳4,833 + ৳10 = ৳299.98, under the ৳300 cap.
        $breakdown = $this->calculator()->calculate($this->quote([new TicketLine('Gold', 483300, 1)], FeeMode::Absorb));

        $this->assertSame(29998, $breakdown->lines[0]->commissionPerTicket);
    }

    public function test_plans_without_a_cap_charge_the_full_rate(): void
    {
        $plan = $this->starter(['per_ticket_cap' => null]);

        $breakdown = $this->calculator()->calculate(new FeeQuote($plan, [new TicketLine('Platinum', 1000000, 1)], FeeMode::Absorb, self::BKASH_ONLY));

        $this->assertSame(61000, $breakdown->lines[0]->commissionPerTicket);
    }

    /**
     * @return array<string, array{int, int}>
     */
    public static function tierBoundaries(): array
    {
        return [
            'smallest band' => [1, 600],
            'top of first band' => [500, 600],
            'first ticket of second band' => [501, 550],
            'top of second band' => [2000, 550],
            'third band' => [2001, 500],
            'open-ended band' => [50000, 450],
        ];
    }

    #[DataProvider('tierBoundaries')]
    public function test_volume_tiers_lower_the_rate_as_the_audience_grows(int $attendees, int $expectedBps): void
    {
        $breakdown = $this->calculator()->calculate($this->quote([new TicketLine('General', 100000, 1)], expectedAttendees: $attendees));

        $this->assertSame($expectedBps, $breakdown->rateBps);
    }

    public function test_attendees_default_to_the_total_ticket_quantity(): void
    {
        $breakdown = $this->calculator()->calculate($this->quote([new TicketLine('General', 100000, 400), new TicketLine('VIP', 300000, 200)]));

        $this->assertSame(600, $breakdown->attendees);
        $this->assertSame(550, $breakdown->rateBps);
    }

    public function test_gateway_fees_are_weighted_by_the_payment_mix(): void
    {
        $quote = $this->quote([new TicketLine('General', 100000, 1)], FeeMode::Absorb, paymentMix: ['bkash' => 1, 'card_international' => 1]);

        $this->assertSame(2250, $this->calculator()->calculate($quote)->gatewayFee);
    }

    public function test_blended_gateway_fees_round_half_up_including_fixed_fees(): void
    {
        // bKash ৳15.00 and local card ৳25.01 average to ৳20.005.
        $quote = $this->quote([new TicketLine('General', 100000, 1)], FeeMode::Absorb, paymentMix: ['bkash' => 1, 'card_local' => 1]);

        $this->assertSame(2001, $this->calculator()->calculate($quote)->gatewayFee);
    }

    public function test_an_empty_payment_mix_uses_the_default_checkout_mix(): void
    {
        $tickets = [new TicketLine('General', 100000, 10)];

        $default = $this->calculator()->calculate($this->quote($tickets, paymentMix: []));
        $explicit = $this->calculator()->calculate($this->quote($tickets, paymentMix: FeeCalculator::DEFAULT_PAYMENT_MIX));

        $this->assertSame($explicit->toArray(), $default->toArray());
    }

    public function test_add_ons_are_deducted_and_carry_vat(): void
    {
        $quote = $this->quote([new TicketLine('General', 100000, 1)], addons: ['seat-map' => 1, 'sms' => 1000]);

        $breakdown = $this->calculator()->calculate($quote);

        $this->assertSame(200000, $breakdown->addons);
        $this->assertSame(31050, $breakdown->vat, 'VAT on ৳70 fee plus ৳2,000 add-ons');
        $this->assertSame(100000 - 200000 - 31050, $breakdown->payout);
    }

    public function test_add_ons_with_zero_quantity_are_left_out(): void
    {
        $breakdown = $this->calculator()->calculate($this->quote([new TicketLine('General', 100000, 1)], addons: ['seat-map' => 0, 'sms' => 0]));

        $this->assertSame([], $breakdown->addonLines);
        $this->assertSame(0, $breakdown->addons);
    }

    public function test_per_event_add_ons_charge_once_whatever_the_quantity(): void
    {
        $breakdown = $this->calculator()->calculate($this->quote([new TicketLine('General', 100000, 1)], addons: ['seat-map' => 3]));

        $this->assertSame(150000, $breakdown->addons);
    }

    public function test_unknown_payment_methods_are_rejected(): void
    {
        $this->expectException(InvalidArgumentException::class);

        $this->calculator()->calculate($this->quote([new TicketLine('General', 100000, 1)], paymentMix: ['crypto' => 100]));
    }

    public function test_a_payment_mix_with_no_shares_is_rejected(): void
    {
        $this->expectException(InvalidArgumentException::class);

        $this->calculator()->calculate($this->quote([new TicketLine('General', 100000, 1)], paymentMix: ['bkash' => 0]));
    }

    public function test_unknown_add_ons_are_rejected(): void
    {
        $this->expectException(InvalidArgumentException::class);

        $this->calculator()->calculate($this->quote([new TicketLine('General', 100000, 1)], addons: ['fireworks' => 1]));
    }

    public function test_bps_rounding_is_half_up_to_the_paisa(): void
    {
        $this->assertSame(1, FeeCalculator::applyBps(1, 5000));
        $this->assertSame(0, FeeCalculator::applyBps(1, 4999));
        $this->assertSame(1064, FeeCalculator::applyBps(7095, 1500));
    }

    public function test_small_events_are_cheapest_on_the_free_plan(): void
    {
        $quote = $this->quote([new TicketLine('General', 50000, 100)], FeeMode::Absorb);

        $ranking = $this->calculator()->comparePlans($quote, [$this->pro(), $this->starter()]);

        $this->assertSame(['starter', 'pro'], array_map(fn (array $row) => $row['plan']->slug, $ranking));
        $this->assertSame($ranking[1]['breakdown']->payout - 999900, $ranking[1]['net']);
    }

    public function test_large_events_are_cheapest_on_a_paid_plan_despite_the_subscription(): void
    {
        $quote = $this->quote([new TicketLine('General', 200000, 5000)], FeeMode::Absorb);

        $ranking = $this->calculator()->comparePlans($quote, [$this->starter(), $this->pro()]);

        $this->assertSame('pro', $ranking[0]['plan']->slug);
    }

    public function test_pay_per_event_plans_are_charged_their_event_price(): void
    {
        $payPerEvent = $this->pro(['slug' => 'pay-per-event', 'monthly_price' => 0, 'per_event_price' => 499900]);

        $ranking = $this->calculator()->comparePlans($this->quote([new TicketLine('General', 100000, 10)]), [$payPerEvent]);

        $this->assertSame(499900, $ranking[0]['plan_cost']);
    }

    public function test_equally_good_plans_keep_their_display_order(): void
    {
        $quote = $this->quote([new TicketLine('RSVP', 0, 100)]);

        $ranking = $this->calculator()->comparePlans($quote, [$this->starter(['slug' => 'second', 'sort_order' => 2]), $this->starter(['slug' => 'first', 'sort_order' => 1])]);

        $this->assertSame(['first', 'second'], array_map(fn (array $row) => $row['plan']->slug, $ranking));
    }

    public function test_the_snapshot_records_the_rates_used(): void
    {
        $snapshot = $this->calculator()->calculate($this->quote([new TicketLine('General', 100000, 1)], FeeMode::Absorb))->toArray();

        $this->assertSame('starter', $snapshot['plan']);
        $this->assertSame('absorb', $snapshot['fee_mode']);
        $this->assertSame(600, $snapshot['rate_bps']);
        $this->assertSame(1500, $snapshot['vat_bps']);
        $this->assertSame(955, $snapshot['effective_bps']);
    }

    private function calculator(): FeeCalculator
    {
        $rule = fn (string $method, int $bps, int $fixed = 0) => new GatewayFeeRule(['gateway' => PaymentGateway::Eps, 'method' => $method, 'percent_bps' => $bps, 'fixed' => $fixed]);

        return new FeeCalculator(
            [$rule('bkash', 150), $rule('mobile_banking', 200), $rule('card_local', 250, 1), $rule('card_international', 300)],
            [
                new Addon(['slug' => 'seat-map', 'name' => 'Seat map', 'pricing' => AddonPricing::PerEvent, 'price' => 150000]),
                new Addon(['slug' => 'sms', 'name' => 'SMS', 'pricing' => AddonPricing::PerUnit, 'price' => 50]),
            ],
            1500,
        );
    }

    /**
     * @param  list<TicketLine>  $tickets
     * @param  array<string, int>  $paymentMix
     * @param  array<string, int>  $addons
     */
    private function quote(array $tickets, FeeMode $feeMode = FeeMode::PassOn, array $paymentMix = self::BKASH_ONLY, array $addons = [], ?int $expectedAttendees = null): FeeQuote
    {
        return new FeeQuote($this->starter(), $tickets, $feeMode, $paymentMix, $addons, $expectedAttendees);
    }

    /**
     * @param  array<string, mixed>  $overrides
     */
    private function starter(array $overrides = []): Plan
    {
        $plan = new Plan($overrides + ['slug' => 'starter', 'monthly_price' => 0, 'commission_bps' => 600, 'per_ticket_fixed' => 1000, 'per_ticket_cap' => 30000, 'sort_order' => 0]);

        return $plan->setRelation('commissionTiers', collect([[0, 500, 600], [501, 2000, 550], [2001, 10000, 500], [10001, null, 450]])
            ->map(fn (array $tier) => new PlanCommissionTier(['min_attendees' => $tier[0], 'max_attendees' => $tier[1], 'commission_bps' => $tier[2]])));
    }

    /**
     * @param  array<string, mixed>  $overrides
     */
    private function pro(array $overrides = []): Plan
    {
        return (new Plan($overrides + ['slug' => 'pro', 'monthly_price' => 999900, 'commission_bps' => 250, 'per_ticket_fixed' => 500, 'per_ticket_cap' => 20000, 'sort_order' => 2]))
            ->setRelation('commissionTiers', collect());
    }
}
