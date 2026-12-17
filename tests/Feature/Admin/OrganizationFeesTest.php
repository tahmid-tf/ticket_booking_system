<?php

namespace Tests\Feature\Admin;

use App\Enums\EventStatus;
use App\Filament\Resources\Organizations\Pages\ListOrganizations;
use App\Filament\Resources\Organizations\Pages\ViewOrganization;
use App\Models\Event;
use App\Models\Organization;
use App\Models\Plan;
use App\Models\Subscription;
use App\Models\TicketType;
use App\Support\Billing\OrganizationFees;
use App\Support\Events\EventPricing;
use Filament\Actions\Testing\TestAction;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
use Tests\TestCase;

class OrganizationFeesTest extends TestCase
{
    use CreatesStaff, RefreshDatabase;

    public function test_a_new_organization_uses_the_default_fees(): void
    {
        $organization = Organization::factory()->create();

        $this->assertSame(5000, $organization->serviceCharge());
        $this->assertSame(250, $organization->gatewayFeeBps());
        $this->assertFalse($organization->hasCustomFees());
    }

    public function test_the_organizations_table_shows_each_organizations_fees(): void
    {
        $this->signInAsStaff('admin');
        $default = Organization::factory()->create(['name' => 'Default Events']);
        $custom = Organization::factory()->create(['name' => 'Custom Events', 'service_charge' => 3000, 'gateway_fee_bps' => 175]);

        Livewire::test(ListOrganizations::class)
            ->assertCanSeeTableRecords([$default, $custom])
            ->assertTableColumnStateSet('service_charge', '৳50', $default)
            ->assertTableColumnStateSet('gateway_fee_bps', '2.5%', $default)
            ->assertTableColumnStateSet('service_charge', '৳30', $custom)
            ->assertTableColumnStateSet('gateway_fee_bps', '1.75%', $custom)
            ->filterTable('custom_fees', true)
            ->assertCanSeeTableRecords([$custom])
            ->assertCanNotSeeTableRecords([$default]);
    }

    public function test_an_admin_sets_fees_in_taka_and_percent_and_it_is_audited(): void
    {
        $admin = $this->signInAsStaff('admin');
        $organization = Organization::factory()->create();

        Livewire::test(ViewOrganization::class, ['record' => $organization->getRouteKey()])
            ->callAction('fees', ['service_charge' => '35.50', 'gateway_fee' => '1.9', 'apply_to_events_on_sale' => false])
            ->assertHasNoActionErrors();

        $organization->refresh();
        $this->assertSame(3550, $organization->service_charge);
        $this->assertSame(190, $organization->gateway_fee_bps);
        $this->assertDatabaseHas('activity_log', ['log_name' => 'audit', 'description' => 'admin.fees.update', 'organization_id' => $organization->id, 'causer_id' => $admin->id]);
    }

    public function test_empty_fields_go_back_to_the_defaults(): void
    {
        $this->signInAsStaff('admin');
        $organization = Organization::factory()->create(['service_charge' => 3000, 'gateway_fee_bps' => 175]);

        Livewire::test(ViewOrganization::class, ['record' => $organization->getRouteKey()])
            ->callAction('fees', ['service_charge' => null, 'gateway_fee' => null]);

        $organization->refresh();
        $this->assertNull($organization->service_charge);
        $this->assertNull($organization->gateway_fee_bps);
        $this->assertSame(5000, $organization->serviceCharge());
    }

    public function test_fees_cannot_be_negative_or_absurd(): void
    {
        $this->signInAsStaff('admin');
        $organization = Organization::factory()->create();

        Livewire::test(ViewOrganization::class, ['record' => $organization->getRouteKey()])
            ->callAction('fees', ['service_charge' => '-5', 'gateway_fee' => '50'])
            ->assertHasActionErrors(['service_charge', 'gateway_fee']);

        $this->assertNull($organization->fresh()->service_charge);
    }

    public function test_events_on_sale_keep_their_prices_unless_the_admin_asks_to_update_them(): void
    {
        $this->signInAsStaff('admin');
        $organization = Organization::factory()->create();
        $onSale = Event::factory()->for($organization)->published()->create(['ends_at' => now()->addWeek(), 'fee_snapshot' => OrganizationFees::snapshot($organization)]);
        $ended = Event::factory()->for($organization)->published()->create(['starts_at' => now()->subWeek(), 'ends_at' => now()->subDays(6), 'fee_snapshot' => OrganizationFees::snapshot($organization)]);

        Livewire::test(ViewOrganization::class, ['record' => $organization->getRouteKey()])
            ->callAction('fees', ['service_charge' => '20', 'gateway_fee' => '2', 'apply_to_events_on_sale' => false]);
        $this->assertSame(5000, $onSale->fresh()->fee_snapshot['per_ticket_fixed']);

        Livewire::test(ViewOrganization::class, ['record' => $organization->getRouteKey()])
            ->callAction('fees', ['service_charge' => '20', 'gateway_fee' => '2', 'apply_to_events_on_sale' => true]);

        $snapshot = $onSale->fresh()->fee_snapshot;
        $this->assertSame(2000, $snapshot['per_ticket_fixed']);
        $this->assertSame(200, $snapshot['gateway_rules'][0]['percent_bps']);
        $this->assertSame(5000, $ended->fresh()->fee_snapshot['per_ticket_fixed']);
        $this->assertSame(EventStatus::Published, $onSale->fresh()->status);
    }

    public function test_buyers_pay_the_organizations_own_fees(): void
    {
        $prices = collect([null, 2000])->map(function (?int $serviceCharge) {
            $organization = Organization::factory()->create(['service_charge' => $serviceCharge, 'gateway_fee_bps' => $serviceCharge ? 0 : null]);
            Subscription::factory()->for($organization)->for(Plan::factory())->create();
            $event = Event::factory()->for($organization)->create(['status' => EventStatus::Draft]);
            $ticket = TicketType::factory()->for($event)->create(['price' => 100_000, 'quantity' => 10]);

            return app(EventPricing::class)->ticketFees($event->fresh())[$ticket->id];
        });

        // Default: ৳50 service charge and 2.5% of ৳1,000 gateway fee.
        $this->assertSame(2500, $prices[0]->gatewayPerTicket);
        $this->assertSame(5000, $prices[0]->commissionPerTicket - $prices[0]->roundingPerTicket);
        // Custom: ৳20 service charge and no gateway fee.
        $this->assertSame(0, $prices[1]->gatewayPerTicket);
        $this->assertSame(2000, $prices[1]->commissionPerTicket - $prices[1]->roundingPerTicket);
        $this->assertLessThan($prices[0]->buyerPrice, $prices[1]->buyerPrice);
    }

    public function test_support_and_finance_cannot_change_fees(): void
    {
        $organization = Organization::factory()->create();

        foreach (['support', 'finance'] as $role) {
            $this->signInAsStaff($role);

            Livewire::test(ViewOrganization::class, ['record' => $organization->getRouteKey()])->assertActionHidden('fees');
        }
    }

    public function test_listing_actions_are_reachable_from_the_table(): void
    {
        $this->signInAsStaff('admin');
        $organization = Organization::factory()->create();

        Livewire::test(ListOrganizations::class)
            ->callAction(TestAction::make('fees')->table($organization), ['service_charge' => '40', 'gateway_fee' => null]);

        $this->assertSame(4000, $organization->fresh()->service_charge);
    }
}
