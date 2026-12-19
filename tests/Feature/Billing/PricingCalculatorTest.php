<?php

namespace Tests\Feature\Billing;

use App\Models\PlatformSetting;
use Database\Seeders\BillingSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\TestCase;

class PricingCalculatorTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        $this->seed(BillingSeeder::class);
    }

    public function test_pricing_is_hidden_everywhere_when_switched_off(): void
    {
        config(['features.public_pricing' => false]);

        $this->get(route('pricing'))->assertNotFound();
        $this->postJson(route('pricing.calculate'))->assertNotFound();
        $this->get(route('home'))->assertInertia(fn (Assert $page) => $page->where('show_pricing', false));
        $this->get(route('sitemap'))->assertOk()->assertDontSee(route('pricing'));
    }

    public function test_the_pricing_page_lists_public_plans_with_a_ready_estimate(): void
    {
        $this->get(route('pricing'))
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('pricing')
                ->where('plans.0.slug', 'starter')
                ->where('plans', fn ($plans) => ! collect($plans)->contains('slug', 'enterprise'))
                ->where('initial.breakdown.plan', 'starter')
                ->has('initial.comparison', 4));
    }

    public function test_calculates_fees_for_the_submitted_event(): void
    {
        $response = $this->postJson(route('pricing.calculate'), [
            'plan' => 'starter',
            'fee_mode' => 'absorb',
            'tickets' => [['name' => 'General', 'price' => 100000, 'quantity' => 1]],
            'payment_mix' => ['bkash' => 100],
        ]);

        $response->assertOk()
            ->assertJsonPath('breakdown.commission', 5000)
            ->assertJsonPath('breakdown.gateway_fee', 2500)
            ->assertJsonPath('breakdown.vat', 750)
            ->assertJsonPath('breakdown.payout', 91750)
            ->assertJsonPath('comparison.0.plan', 'starter');
    }

    public function test_the_calculator_leaves_vat_out_while_it_is_off(): void
    {
        PlatformSetting::put(PlatformSetting::VAT_ENABLED, false);

        $this->postJson(route('pricing.calculate'), [
            'plan' => 'growth',
            'fee_mode' => 'absorb',
            'tickets' => [['name' => 'General', 'price' => 100000, 'quantity' => 1]],
            'addons' => ['sms' => 200],
            'payment_mix' => ['bkash' => 100],
        ])->assertOk()
            ->assertJsonPath('breakdown.vat_bps', 0)
            ->assertJsonPath('breakdown.vat', 0)
            ->assertJsonPath('breakdown.payout', 100000 - 5000 - 2500 - 10000);
    }

    public function test_add_ons_are_priced_from_the_catalogue(): void
    {
        $this->postJson(route('pricing.calculate'), [
            'plan' => 'growth',
            'fee_mode' => 'pass_on',
            'tickets' => [['name' => 'General', 'price' => 50000, 'quantity' => 100]],
            'addons' => ['seat-map' => 1, 'sms' => 200],
        ])->assertOk()->assertJsonPath('breakdown.addons', 150000 + 200 * 50);
    }

    public function test_private_plans_cannot_be_quoted(): void
    {
        $this->postJson(route('pricing.calculate'), [
            'plan' => 'enterprise',
            'fee_mode' => 'pass_on',
            'tickets' => [['price' => 50000, 'quantity' => 10]],
        ])->assertJsonValidationErrors('plan');
    }

    public function test_unknown_add_ons_and_payment_methods_are_rejected(): void
    {
        $this->postJson(route('pricing.calculate'), [
            'plan' => 'starter',
            'fee_mode' => 'pass_on',
            'tickets' => [['price' => 50000, 'quantity' => 10]],
            'addons' => ['fireworks' => 1],
            'payment_mix' => ['crypto' => 100],
        ])->assertJsonValidationErrors(['addons', 'payment_mix']);
    }

    public function test_negative_prices_and_quantities_are_rejected(): void
    {
        $this->postJson(route('pricing.calculate'), [
            'plan' => 'starter',
            'fee_mode' => 'pass_on',
            'tickets' => [['price' => -100, 'quantity' => -1]],
        ])->assertJsonValidationErrors(['tickets.0.price', 'tickets.0.quantity']);
    }
}
