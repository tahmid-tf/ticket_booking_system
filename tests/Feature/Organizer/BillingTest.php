<?php

namespace Tests\Feature\Organizer;

use App\Enums\InvoiceStatus;
use App\Enums\OrganizationRole;
use App\Enums\SubscriptionStatus;
use App\Models\Organization;
use App\Models\PayoutAccount;
use App\Models\Plan;
use App\Models\PlatformSetting;
use App\Models\Subscription;
use App\Models\SubscriptionInvoice;
use App\Models\User;
use Database\Seeders\BillingSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Collection;
use Illuminate\Support\Uri;
use Illuminate\Testing\TestResponse;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\TestCase;

/**
 * Seeded plans: Starter free, Growth ৳2,999/month, Pro ৳9,999/month; VAT 15%.
 */
class BillingTest extends TestCase
{
    use RefreshDatabase;

    private User $owner;

    private Organization $organization;

    protected function setUp(): void
    {
        parent::setUp();

        $this->seed(BillingSeeder::class);
        $this->owner = User::factory()->create();
        $this->organization = Organization::factory()->withMember(OrganizationRole::Owner, $this->owner)->create(['kyc_submitted_at' => now()]);
        PayoutAccount::factory()->for($this->organization)->create();
    }

    public function test_upgrading_from_free_raises_an_invoice_and_keeps_starter_until_paid(): void
    {
        $this->subscribe('starter');

        $response = $this->actingAs($this->owner)->post(route('organizer.billing.plan'), ['plan' => 'growth']);

        $invoice = SubscriptionInvoice::sole();
        $response->assertRedirect(route('organizer.billing.invoices.show', $invoice));
        $this->assertSame(299900, $invoice->subtotal);
        $this->assertSame(44985, $invoice->vat);
        $this->assertSame(344885, $invoice->total);
        $this->assertSame('starter', $this->organization->fresh()->currentPlan()->slug);
    }

    public function test_plan_invoices_have_no_vat_while_it_is_off(): void
    {
        PlatformSetting::put(PlatformSetting::VAT_ENABLED, false);
        $this->subscribe('starter');

        $this->actingAs($this->owner)->get(route('organizer.billing'))->assertInertia(fn (Assert $page) => $page
            ->where('vatPercent', 0)
            ->where('plans', fn (Collection $plans) => $plans->firstWhere('slug', 'growth')['amount_due'] === 299_900));

        $invoice = $this->startUpgrade('growth');

        $this->assertSame([299_900, 0, 299_900], [$invoice->subtotal, $invoice->vat, $invoice->total]);
        $this->view('invoices.subscription', ['invoice' => $invoice])->assertDontSee('VAT')->assertSee('BDT 2,999.00');
        $this->get(route('organizer.billing.invoices.download', $invoice))->assertOk()->assertHeader('content-type', 'application/pdf');
    }

    public function test_paying_through_the_gateway_activates_the_new_plan(): void
    {
        $this->subscribe('starter');
        $invoice = $this->startUpgrade('growth');

        $this->payInSandbox($invoice, 'pay')->assertRedirect(route('organizer.billing'));

        $invoice->refresh();
        $this->assertSame(InvoiceStatus::Paid, $invoice->status);
        $this->assertNotNull($invoice->gateway_txn_id);
        $this->assertSame('growth', $this->organization->fresh()->currentPlan()->slug);
        $this->assertSame(1, $this->organization->subscriptions()->where('status', SubscriptionStatus::Active)->count());
    }

    public function test_a_cancelled_payment_leaves_the_invoice_unpaid(): void
    {
        $this->subscribe('starter');
        $invoice = $this->startUpgrade('growth');

        $this->payInSandbox($invoice, 'cancel')->assertRedirect(route('organizer.billing.invoices.show', $invoice));

        $this->assertSame(InvoiceStatus::Open, $invoice->fresh()->status);
        $this->assertSame('starter', $this->organization->fresh()->currentPlan()->slug);
    }

    public function test_returning_with_another_checkout_reference_is_rejected(): void
    {
        $this->subscribe('starter');
        $invoice = $this->startUpgrade('growth');
        $this->post(route('organizer.billing.invoices.checkout', $invoice), ['gateway' => 'bkash']);

        $this->get(route('organizer.billing.invoices.return', [$invoice, 'bkash']).'?reference=sbx_forged')
            ->assertRedirect(route('organizer.billing.invoices.show', $invoice));

        $this->assertSame(InvoiceStatus::Open, $invoice->fresh()->status);
    }

    public function test_coming_back_twice_does_not_pay_twice(): void
    {
        $this->subscribe('starter');
        $invoice = $this->startUpgrade('growth');
        $this->payInSandbox($invoice, 'pay');
        $periodEnd = $this->organization->fresh()->activeSubscription->current_period_end;

        $this->get(route('organizer.billing.invoices.return', [$invoice, 'bkash']).'?reference='.$invoice->fresh()->gateway_reference);

        $this->assertEquals($periodEnd, $this->organization->fresh()->activeSubscription->current_period_end);
        $this->assertSame(1, $this->organization->subscriptions()->where('status', SubscriptionStatus::Active)->count());
    }

    public function test_upgrading_mid_period_credits_the_unused_time(): void
    {
        $this->freezeSecond();
        $this->subscribe('growth', start: now()->subDays(15), end: now()->addDays(15));

        $this->actingAs($this->owner)->post(route('organizer.billing.plan'), ['plan' => 'pro']);

        $invoice = SubscriptionInvoice::sole();
        $this->assertSame(149950, $invoice->credit);
        $this->assertSame(999900 - 149950, $invoice->subtotal);
        $this->assertSame('growth', $this->organization->fresh()->currentPlan()->slug);
    }

    public function test_downgrades_wait_for_the_end_of_the_paid_period(): void
    {
        $subscription = $this->subscribe('pro', end: now()->addDays(10));

        $this->actingAs($this->owner)->post(route('organizer.billing.plan'), ['plan' => 'starter'])->assertSessionHas('success');

        $this->assertSame('pro', $this->organization->fresh()->currentPlan()->slug);
        $this->assertSame('starter', $subscription->fresh()->scheduledPlan->slug);

        $this->travel(11)->days();
        $this->artisan('billing:renew-subscriptions')->assertSuccessful();

        $this->assertSame('starter', $this->organization->fresh()->currentPlan()->slug);
        $this->assertSame(0, SubscriptionInvoice::count());
    }

    public function test_a_scheduled_downgrade_can_be_called_off(): void
    {
        $subscription = $this->subscribe('pro', end: now()->addDays(10));
        $this->actingAs($this->owner)->post(route('organizer.billing.plan'), ['plan' => 'growth']);

        $this->delete(route('organizer.billing.scheduled.destroy'));

        $this->assertNull($subscription->fresh()->scheduled_plan_id);
    }

    public function test_renewal_invoices_fall_back_to_starter_rates_when_left_unpaid(): void
    {
        $this->subscribe('growth', end: now()->subMinute());

        $this->artisan('billing:renew-subscriptions');
        $invoice = SubscriptionInvoice::sole();
        $this->assertSame(InvoiceStatus::Open, $invoice->status);
        $this->assertSame('growth', $this->organization->fresh()->currentPlan()->slug, 'still inside the grace period');

        $this->travel(8)->days();
        $this->artisan('billing:renew-subscriptions');
        $this->assertSame('starter', $this->organization->fresh()->currentPlan()->slug);

        $this->actingAs($this->owner);
        $this->payInSandbox($invoice, 'pay');
        $this->assertSame('growth', $this->organization->fresh()->currentPlan()->slug);
    }

    public function test_nothing_is_invoiced_while_billing_is_switched_off(): void
    {
        config(['features.organizer_billing' => false]);
        $this->subscribe('growth', end: now()->subMinute());

        $this->artisan('billing:renew-subscriptions')->assertSuccessful();

        $this->assertSame(0, SubscriptionInvoice::count());
        $this->assertSame('growth', $this->organization->fresh()->currentPlan()->slug);
    }

    public function test_free_plans_renew_without_an_invoice(): void
    {
        $subscription = $this->subscribe('starter', end: now()->subMinute());

        $this->artisan('billing:renew-subscriptions');

        $this->assertTrue($subscription->fresh()->current_period_end->isFuture());
        $this->assertSame(0, SubscriptionInvoice::count());
    }

    public function test_choosing_a_new_plan_voids_an_unpaid_upgrade(): void
    {
        $this->subscribe('starter');
        $first = $this->startUpgrade('growth');

        $this->post(route('organizer.billing.plan'), ['plan' => 'pro']);

        $this->assertSame(InvoiceStatus::Void, $first->fresh()->status);
        $this->assertSame(1, SubscriptionInvoice::where('status', InvoiceStatus::Open)->count());
    }

    public function test_pay_per_event_plans_are_not_subscriptions(): void
    {
        $this->subscribe('starter');

        $this->actingAs($this->owner)->post(route('organizer.billing.plan'), ['plan' => 'pay-per-event'])->assertSessionHasErrors('plan');
    }

    public function test_finance_members_manage_billing_but_managers_and_scanners_cannot(): void
    {
        $this->subscribe('starter');
        [$finance, $manager] = [User::factory()->create(), User::factory()->create()];
        $this->organization->members()->attach($finance, ['role' => OrganizationRole::Finance]);
        $this->organization->members()->attach($manager, ['role' => OrganizationRole::Manager]);

        $this->actingAs($finance)->get(route('organizer.billing'))->assertOk();
        $this->actingAs($manager)->get(route('organizer.billing'))->assertForbidden();
        $this->actingAs($manager)->post(route('organizer.billing.plan'), ['plan' => 'growth'])->assertForbidden();
    }

    public function test_invoices_of_another_organization_are_not_found(): void
    {
        $this->subscribe('starter');
        $other = Organization::factory()->create();
        $foreign = SubscriptionInvoice::create([
            'number' => 'INV-2026-999999', 'subscription_id' => Subscription::factory()->for($other)->for(Plan::firstWhere('slug', 'growth'))->create()->id,
            'organization_id' => $other->id, 'plan_id' => Plan::firstWhere('slug', 'growth')->id, 'description' => 'Growth', 'subtotal' => 1, 'vat' => 0, 'total' => 1,
            'status' => InvoiceStatus::Open, 'period_start' => now(), 'period_end' => now()->addMonth(),
        ]);

        $this->actingAs($this->owner)->get(route('organizer.billing.invoices.show', $foreign))->assertNotFound();
        $this->get(route('organizer.billing.invoices.download', $foreign))->assertNotFound();
    }

    public function test_invoices_download_as_pdf(): void
    {
        $this->subscribe('starter');
        $invoice = $this->startUpgrade('growth');

        $response = $this->get(route('organizer.billing.invoices.download', $invoice));

        $response->assertOk()->assertHeader('content-type', 'application/pdf');
        $this->assertStringContainsString($invoice->number.'.pdf', $response->headers->get('content-disposition'));
    }

    public function test_starter_is_the_current_plan_before_any_plan_is_chosen(): void
    {
        $this->actingAs($this->owner)->get(route('organizer.billing'))->assertInertia(fn (Assert $page) => $page
            ->where('current.plan.slug', 'starter')
            ->where('plans', fn (Collection $plans) => $plans->pluck('outcome', 'slug')->all() === [
                'starter' => 'current',
                'growth' => 'awaiting_payment',
                'pro' => 'awaiting_payment',
            ])
        );
    }

    private function subscribe(string $slug, mixed $start = null, mixed $end = null): Subscription
    {
        return Subscription::factory()->for($this->organization)->for(Plan::firstWhere('slug', $slug))->create([
            'current_period_start' => $start ?? now()->subDay(),
            'current_period_end' => $end ?? now()->addMonth()->subDay(),
        ]);
    }

    private function startUpgrade(string $slug): SubscriptionInvoice
    {
        $this->actingAs($this->owner)->post(route('organizer.billing.plan'), ['plan' => $slug]);

        return SubscriptionInvoice::where('status', InvoiceStatus::Open)->latest('id')->firstOrFail();
    }

    /**
     * Walk the sandbox checkout: start checkout, choose an outcome, follow the return link.
     */
    private function payInSandbox(SubscriptionInvoice $invoice, string $outcome): TestResponse
    {
        $checkout = $this->post(route('organizer.billing.invoices.checkout', $invoice), ['gateway' => 'bkash']);
        $sandboxUrl = $checkout->headers->get('Location') ?? $checkout->headers->get('X-Inertia-Location');
        $reference = basename(parse_url($sandboxUrl, PHP_URL_PATH));

        $returnUrl = $this->post(route('payments.sandbox.complete', $reference), ['outcome' => $outcome])->headers->get('Location');

        return $this->get((string) Uri::of($returnUrl));
    }
}
