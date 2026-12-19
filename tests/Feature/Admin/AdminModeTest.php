<?php

namespace Tests\Feature\Admin;

use App\Enums\OrderStatus;
use App\Enums\OrganizationRole;
use App\Filament\Resources\Organizations\OrganizationResource;
use App\Filament\Resources\Organizations\Pages\ListOrganizations;
use App\Filament\Resources\Organizations\Pages\ViewOrganization;
use App\Models\Order;
use App\Models\Organization;
use App\Models\PayoutAccount;
use App\Models\Plan;
use App\Models\Subscription;
use App\Models\User;
use App\Support\Admin\AdminMode;
use Filament\Actions\Testing\TestAction;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Mail;
use Inertia\Testing\AssertableInertia as Assert;
use Livewire\Livewire;
use Tests\Feature\Checkout\BuildsCheckouts;
use Tests\TestCase;

class AdminModeTest extends TestCase
{
    use BuildsCheckouts, CreatesStaff, RefreshDatabase;

    private Order $order;

    private Organization $organization;

    private User $owner;

    protected function setUp(): void
    {
        parent::setUp();
        Mail::fake();

        $event = $this->onSaleEvent();
        $this->order = $this->buyThroughSandbox($event, 2);
        auth()->logout();

        $this->organization = $event->organization;
        $this->organization->update(['kyc_submitted_at' => now()]);
        PayoutAccount::factory()->for($this->organization)->create();
        Subscription::factory()->for($this->organization)->for(Plan::factory())->create();
        $this->owner = User::factory()->create(['name' => 'Olivia Owner']);
        $this->organization->members()->attach($this->owner, ['role' => OrganizationRole::Owner]);
    }

    public function test_an_admin_picks_an_organization_and_opens_its_organizer_panel(): void
    {
        $admin = $this->signInAsStaff('admin');

        Livewire::test(ListOrganizations::class)
            ->callAction(TestAction::make('open')->table($this->organization))
            ->assertRedirect(route('organizer.dashboard'));

        $this->assertAuthenticatedAs($admin);
        $this->assertSame($this->organization->id, session(AdminMode::SESSION_KEY));
        $this->get(route('organizer.dashboard'))->assertOk()->assertInertia(fn (Assert $page) => $page
            ->where('organization.ulid', $this->organization->ulid)
            ->where('organization.role', OrganizationRole::Owner->value)
            ->where('adminMode.organization', $this->organization->name));
        $this->assertDatabaseHas('activity_log', ['log_name' => 'audit', 'description' => 'admin_mode_started', 'organization_id' => $this->organization->id, 'causer_id' => $admin->id]);
    }

    public function test_admin_mode_gives_every_owner_power_including_owner_only_pages(): void
    {
        $this->enterAdminMode();

        foreach (['organizer.team', 'organizer.manager-access.index', 'organizer.audit-log', 'organizer.payouts.index', 'organizer.deletion-requests.index'] as $page) {
            $this->get(route($page))->assertOk();
        }
    }

    public function test_an_admin_refunds_an_order_and_the_organization_sees_who_did_it(): void
    {
        config(['features.refunds' => true]);
        $admin = $this->enterAdminMode();

        $this->post(route('organizer.orders.refund', $this->order->ulid), ['type' => 'full', 'include_fees' => true, 'reason' => 'Buyer cannot attend'])
            ->assertSessionHasNoErrors();

        $this->assertSame(OrderStatus::Refunded, $this->order->fresh()->status);
        $this->assertSame($admin->id, $this->order->refunds()->sole()->requested_by);

        $this->actingAs($this->owner)->get(route('organizer.audit-log'))->assertOk()->assertInertia(fn (Assert $page) => $page
            ->component('organizer/audit-log')
            ->where('entries.data.0.action', 'Refunded an order')
            ->where('entries.data.0.actor', $admin->name)
            ->where('entries.data.0.by_admin', true)
            ->where('entries.data.0.subject', $this->order->reference)
            ->where('entries.data.0.details.reason', 'Buyer cannot attend'));
    }

    public function test_leaving_admin_mode_returns_to_the_organization_in_the_admin_panel(): void
    {
        $this->enterAdminMode();

        $this->delete(route('organizer.admin-mode.destroy'))->assertRedirect(OrganizationResource::getUrl('view', ['record' => $this->organization]));

        $this->assertNull(session(AdminMode::SESSION_KEY));
        $this->get(route('organizer.team'))->assertRedirect(route('organizer.onboarding'));
        $this->assertDatabaseHas('activity_log', ['log_name' => 'audit', 'description' => 'admin_mode_ended', 'organization_id' => $this->organization->id]);
    }

    public function test_leaving_admin_mode_from_the_banner_loads_the_admin_panel_as_a_full_page(): void
    {
        $this->enterAdminMode();

        $this->withHeaders(['X-Inertia' => 'true'])
            ->delete(route('organizer.admin-mode.destroy'))
            ->assertStatus(409)
            ->assertHeader('X-Inertia-Location', OrganizationResource::getUrl('view', ['record' => $this->organization]));
        $this->assertNull(session(AdminMode::SESSION_KEY));
    }

    public function test_support_and_finance_staff_cannot_run_an_organization(): void
    {
        foreach (['support', 'finance'] as $role) {
            $this->signInAsStaff($role);

            Livewire::test(ViewOrganization::class, ['record' => $this->organization->getRouteKey()])->assertActionHidden('open');
        }
    }

    public function test_the_admin_mode_session_means_nothing_without_an_admin_role(): void
    {
        $this->actingAs($this->owner)->withSession([AdminMode::SESSION_KEY => Organization::factory()->onboarded()->create()->id]);

        $this->get(route('organizer.dashboard'))->assertOk()->assertInertia(fn (Assert $page) => $page
            ->where('organization.ulid', $this->organization->ulid)
            ->where('adminMode', null));

        $stranger = User::factory()->create();
        $this->actingAs($stranger)->withSession([AdminMode::SESSION_KEY => $this->organization->id]);
        $this->get(route('organizer.orders.index'))->assertRedirect(route('organizer.onboarding'));
    }

    public function test_an_admin_whose_role_is_removed_loses_admin_mode_at_once(): void
    {
        $admin = $this->enterAdminMode();
        $admin->syncRoles([]);
        app()->forgetScopedInstances();

        $this->get(route('organizer.team'))->assertRedirect(route('organizer.onboarding'));
    }

    public function test_an_organization_that_has_not_finished_setting_up_cannot_be_opened(): void
    {
        $this->signInAsStaff('admin');
        $unfinished = Organization::factory()->create();

        Livewire::test(ViewOrganization::class, ['record' => $unfinished->getRouteKey()])->assertActionDisabled('open');
        $this->assertNull(session(AdminMode::SESSION_KEY));
    }

    private function enterAdminMode(): User
    {
        $admin = $this->signInAsStaff('admin');
        app(AdminMode::class)->start($admin, $this->organization);

        return $admin;
    }
}
