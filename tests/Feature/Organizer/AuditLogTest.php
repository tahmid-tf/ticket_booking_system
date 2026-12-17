<?php

namespace Tests\Feature\Organizer;

use App\Enums\ManagerPermission;
use App\Enums\OrganizationRole;
use App\Filament\Resources\AuditLog\Pages\ListAuditLog;
use App\Models\Organization;
use App\Models\PayoutAccount;
use App\Models\Plan;
use App\Models\Subscription;
use App\Models\Ticket;
use App\Models\User;
use App\Support\Admin\AdminMode;
use App\Support\Audit\AuditTrail;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Mail;
use Inertia\Testing\AssertableInertia as Assert;
use Livewire\Livewire;
use Spatie\Activitylog\Models\Activity;
use Spatie\Permission\Models\Role;
use Tests\Feature\Tickets\IssuesTickets;
use Tests\TestCase;

class AuditLogTest extends TestCase
{
    use IssuesTickets, RefreshDatabase;

    private Organization $organization;

    private User $owner;

    private Ticket $ticket;

    protected function setUp(): void
    {
        parent::setUp();
        Mail::fake();

        $order = $this->paidOrder(2);
        $this->ticket = $order->tickets()->orderBy('id')->first();
        $this->organization = $order->event->organization;
        $this->organization->update(['kyc_submitted_at' => now()]);
        PayoutAccount::factory()->for($this->organization)->create();
        Subscription::factory()->for($this->organization)->for(Plan::factory())->create();
        $this->owner = User::factory()->create(['name' => 'Olivia Owner']);
        $this->organization->members()->attach($this->owner, ['role' => OrganizationRole::Owner]);
    }

    public function test_a_team_change_is_recorded_with_who_what_and_which_item(): void
    {
        $this->actingAs($this->owner)
            ->delete(route('organizer.orders.tickets.destroy', [$this->ticket->order->ulid, $this->ticket->ulid]), ['reason' => 'Duplicate entry'])
            ->assertSessionHasNoErrors();

        $entry = Activity::where('log_name', AuditTrail::LOG_NAME)->sole();
        $this->assertSame('organizer.orders.tickets.destroy', $entry->description);
        $this->assertSame($this->organization->id, $entry->organization_id);
        $this->assertSame($this->owner->id, $entry->causer_id);
        $this->assertFalse($entry->properties['by_admin']);
        $this->assertSame('Duplicate entry', $entry->properties['details']['reason']);
    }

    public function test_refused_and_invalid_requests_are_not_recorded(): void
    {
        $manager = User::factory()->create();
        $this->organization->members()->attach($manager, ['role' => OrganizationRole::Manager]);

        $this->actingAs($manager)
            ->delete(route('organizer.orders.tickets.destroy', [$this->ticket->order->ulid, $this->ticket->ulid]), ['reason' => 'No access'])
            ->assertForbidden();
        $this->actingAs($this->owner)
            ->delete(route('organizer.orders.tickets.destroy', [$this->ticket->order->ulid, $this->ticket->ulid]), ['reason' => ''])
            ->assertSessionHasErrors('reason');

        $this->assertSame(0, Activity::where('log_name', AuditTrail::LOG_NAME)->count());
    }

    public function test_passwords_never_reach_the_log(): void
    {
        $this->actingAs($this->owner)->post(route('organizer.team.managers.store'), [
            'name' => 'Nadia Rahman',
            'email' => 'nadia@example.com',
            'password' => 'S3cret-passw0rd!',
            'password_confirmation' => 'S3cret-passw0rd!',
        ])->assertSessionHasNoErrors();

        $entry = Activity::where('log_name', AuditTrail::LOG_NAME)->sole();
        $this->assertSame('nadia@example.com', $entry->properties['details']['email']);
        $this->assertStringNotContainsString('S3cret', json_encode($entry->properties));
    }

    public function test_only_owners_see_the_organizations_audit_log(): void
    {
        $manager = User::factory()->create();
        $this->organization->members()->attach($manager, ['role' => OrganizationRole::Manager, 'permissions' => ManagerPermission::values()]);

        $this->actingAs($manager)->get(route('organizer.audit-log'))->assertForbidden();
        $this->actingAs($this->owner)->get(route('organizer.audit-log'))->assertOk();
    }

    public function test_an_organization_sees_only_its_own_entries_and_can_filter_admin_changes(): void
    {
        $admin = $this->admin();
        AuditTrail::record($this->organization, $this->owner, 'organizer.details.update');
        AuditTrail::record($this->organization, $admin, 'admin.fees.update', byAdmin: true);
        AuditTrail::record(Organization::factory()->create(), $admin, 'admin.fees.update', byAdmin: true);

        $this->actingAs($this->owner)->get(route('organizer.audit-log'))->assertInertia(fn (Assert $page) => $page
            ->has('entries.data', 2));
        $this->get(route('organizer.audit-log', ['who' => 'admin']))->assertInertia(fn (Assert $page) => $page
            ->has('entries.data', 1)
            ->where('entries.data.0.action', 'Changed fees')
            ->where('entries.data.0.by_admin', true));
        $this->get(route('organizer.audit-log', ['who' => 'team', 'search' => 'Olivia']))->assertInertia(fn (Assert $page) => $page
            ->has('entries.data', 1)
            ->where('entries.data.0.actor', 'Olivia Owner'));
    }

    public function test_repeated_autosaves_are_folded_into_one_entry(): void
    {
        $event = $this->ticket->order->event;

        AuditTrail::record($this->organization, $this->owner, 'organizer.events.basics', $event);
        AuditTrail::record($this->organization, $this->owner, 'organizer.events.basics', $event);
        AuditTrail::record($this->organization, $this->owner, 'organizer.events.basics', $event);

        $entry = Activity::where('log_name', AuditTrail::LOG_NAME)->sole();
        $this->assertSame(3, $entry->properties['saves']);
    }

    public function test_admin_changes_in_admin_mode_are_marked_as_admin(): void
    {
        $admin = $this->admin();
        $this->actingAs($admin);
        app(AdminMode::class)->start($admin, $this->organization);

        $this->delete(route('organizer.orders.tickets.destroy', [$this->ticket->order->ulid, $this->ticket->ulid]), ['reason' => 'Fraud'])
            ->assertSessionHasNoErrors();

        $entry = Activity::where('log_name', AuditTrail::LOG_NAME)->where('description', 'organizer.orders.tickets.destroy')->sole();
        $this->assertTrue($entry->properties['by_admin']);
        $this->assertSame($admin->id, $entry->causer_id);
    }

    public function test_admins_see_every_organizations_entries_in_the_admin_panel(): void
    {
        $admin = $this->admin();
        $other = Organization::factory()->create();
        AuditTrail::record($this->organization, $this->owner, 'organizer.details.update');
        AuditTrail::record($other, $admin, 'admin.fees.update', byAdmin: true);
        activity('payouts')->log('payout_account_viewed');

        $this->actingAs($admin);
        Livewire::test(ListAuditLog::class)
            ->assertCountTableRecords(2)
            ->filterTable('organization_id', $other->id)
            ->assertCountTableRecords(1)
            ->removeTableFilters()
            ->filterTable('by_admin', false)
            ->assertCountTableRecords(1);
    }

    private function admin(): User
    {
        $admin = User::factory()->withTwoFactor()->create(['name' => 'Arif Admin']);
        $admin->assignRole(Role::findOrCreate('admin'));

        return $admin;
    }
}
