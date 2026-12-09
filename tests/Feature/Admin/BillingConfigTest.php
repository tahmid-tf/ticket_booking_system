<?php

namespace Tests\Feature\Admin;

use App\Filament\Resources\Plans\Pages\EditPlan;
use App\Filament\Resources\Plans\PlanResource;
use App\Filament\Resources\SubscriptionInvoices\SubscriptionInvoiceResource;
use App\Models\Plan;
use App\Models\User;
use Database\Seeders\BillingSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
use Spatie\Permission\Models\Role;
use Tests\TestCase;

class BillingConfigTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        $this->seed(BillingSeeder::class);
    }

    public function test_plan_prices_are_edited_in_taka_and_rates_in_percent(): void
    {
        $this->actingAs($this->admin('finance'));
        $plan = Plan::firstWhere('slug', 'growth');

        Livewire::test(EditPlan::class, ['record' => $plan->getRouteKey()])
            ->assertSchemaStateSet(['monthly_price' => '2999.00', 'commission_bps' => 4])
            ->fillForm(['monthly_price' => '3499.50', 'commission_bps' => '3.75', 'per_ticket_cap' => ''])
            ->call('save')
            ->assertHasNoFormErrors();

        $plan->refresh();
        $this->assertSame(349950, $plan->monthly_price);
        $this->assertSame(375, $plan->commission_bps);
        $this->assertNull($plan->per_ticket_cap);
    }

    public function test_volume_tiers_are_saved_with_the_plan(): void
    {
        $this->actingAs($this->admin('admin'));
        $plan = Plan::firstWhere('slug', 'starter');

        Livewire::test(EditPlan::class, ['record' => $plan->getRouteKey()])
            ->set('data.commissionTiers', ['new' => ['min_attendees' => 0, 'max_attendees' => null, 'commission_bps' => '5.5']])
            ->call('save')
            ->assertHasNoFormErrors();

        $this->assertSame([550], $plan->commissionTiers()->pluck('commission_bps')->all());
    }

    public function test_support_staff_cannot_open_billing_settings(): void
    {
        $this->actingAs($this->admin('support'));

        $this->get(PlanResource::getUrl('index'))->assertForbidden();
        $this->get(SubscriptionInvoiceResource::getUrl('index'))->assertForbidden();
    }

    public function test_finance_staff_can_review_invoices(): void
    {
        $this->actingAs($this->admin('finance'))->get(SubscriptionInvoiceResource::getUrl('index'))->assertOk();
    }

    private function admin(string $role): User
    {
        $user = User::factory()->withTwoFactor()->create();
        $user->assignRole(Role::findOrCreate($role));

        return $user;
    }
}
