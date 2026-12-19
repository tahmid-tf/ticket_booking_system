<?php

namespace Tests\Feature\Organizer;

use App\Enums\ManagerPermission;
use App\Enums\OrganizationRole;
use App\Models\Order;
use App\Models\Organization;
use App\Models\PayoutAccount;
use App\Models\Plan;
use App\Models\Subscription;
use App\Models\Ticket;
use App\Models\TicketDeletionRequest;
use App\Models\User;
use App\Notifications\TicketDeletionRequestedNotification;
use App\Support\Team\ManagerAccounts;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Notification;
use Inertia\Testing\AssertableInertia as Assert;
use PHPUnit\Framework\Attributes\DataProvider;
use Spatie\Activitylog\Models\Activity;
use Tests\Feature\Tickets\IssuesTickets;
use Tests\TestCase;

class ManagerAccessTest extends TestCase
{
    use IssuesTickets, RefreshDatabase;

    private Order $order;

    private Ticket $ticket;

    private Organization $organization;

    private User $owner;

    private User $manager;

    protected function setUp(): void
    {
        parent::setUp();
        Mail::fake();
        config(['features.refunds' => true]);

        $this->order = $this->paidOrder(2);
        $this->ticket = $this->order->tickets()->orderBy('id')->first();
        $this->organization = $this->order->event->organization;
        $this->organization->update(['kyc_submitted_at' => now()]);
        PayoutAccount::factory()->for($this->organization)->create();
        Subscription::factory()->for($this->organization)->for(Plan::factory())->create();

        $this->owner = User::factory()->create(['name' => 'Olivia Owner']);
        $this->organization->members()->attach($this->owner, ['role' => OrganizationRole::Owner]);
        $this->manager = $this->newManager('Nadia Rahman', 'nadia@example.com');
    }

    public function test_owner_sees_each_manager_and_every_permission(): void
    {
        $this->actingAs($this->owner)->get(route('organizer.manager-access.index'))->assertOk()->assertInertia(fn (Assert $page) => $page
            ->component('organizer/manager-access')
            ->has('managers', 1)
            ->where('managers.0.name', 'Nadia Rahman')
            ->where('managers.0.permissions', [])
            ->has('permissions', count(ManagerPermission::cases())));
    }

    public function test_only_owners_open_or_change_manager_access(): void
    {
        $this->grant([ManagerPermission::Events]);
        $this->actingAs($this->manager);

        $this->get(route('organizer.manager-access.index'))->assertForbidden();
        $this->put(route('organizer.manager-access.update', $this->manager->id), ['permissions' => ManagerPermission::values()])->assertForbidden();
        $this->assertSame([ManagerPermission::Events], $this->freshManager()->organizationPermissions($this->organization));
    }

    public function test_owner_grants_and_revokes_permissions_and_it_is_logged(): void
    {
        $this->actingAs($this->owner)
            ->put(route('organizer.manager-access.update', $this->manager->id), ['permissions' => ['refunds', 'events']])
            ->assertSessionHasNoErrors();

        $this->assertSame([ManagerPermission::Events, ManagerPermission::Refunds], $this->freshManager()->organizationPermissions($this->organization), 'Stored in a fixed order.');

        $this->put(route('organizer.manager-access.update', $this->manager->id), ['permissions' => ['events']])->assertSessionHasNoErrors();
        $this->assertSame([ManagerPermission::Events], $this->freshManager()->organizationPermissions($this->organization));

        $this->assertDatabaseHas('activity_log', ['description' => 'manager_permissions_changed', 'causer_id' => $this->owner->id]);
        $log = Activity::where('description', 'manager_permissions_changed')->latest('id')->first();
        $this->assertSame(['refunds'], $log->properties['revoked']);

        $this->put(route('organizer.manager-access.update', $this->manager->id), ['permissions' => []])->assertSessionHasNoErrors();
        $this->assertSame([], $this->freshManager()->organizationPermissions($this->organization));
    }

    public function test_unknown_permissions_and_non_managers_are_refused(): void
    {
        $this->actingAs($this->owner)
            ->put(route('organizer.manager-access.update', $this->manager->id), ['permissions' => ['payouts']])
            ->assertSessionHasErrors('permissions.0');
        $this->put(route('organizer.manager-access.update', $this->manager->id), [])->assertSessionHasErrors('permissions');

        $finance = User::factory()->create();
        $this->organization->members()->attach($finance, ['role' => OrganizationRole::Finance]);
        $this->put(route('organizer.manager-access.update', $finance->id), ['permissions' => ['events']])->assertNotFound();

        $outsider = User::factory()->create();
        Organization::factory()->onboarded()->withMember(OrganizationRole::Manager, $outsider)->create();
        $this->put(route('organizer.manager-access.update', $outsider->id), ['permissions' => ['events']])->assertNotFound();
    }

    /**
     * Each permission opens exactly its own actions, and nothing else.
     */
    #[DataProvider('permissionAbilities')]
    public function test_each_permission_unlocks_only_its_own_actions(ManagerPermission $permission, string $ability): void
    {
        $abilities = array_unique(array_values(array_map(fn (array $row) => $row[1], self::permissionAbilities())));
        $this->assertFalse($this->freshManager()->can($ability, $this->organization), 'A manager starts view only.');

        $this->grant([$permission]);
        $manager = $this->freshManager();

        foreach ($abilities as $other) {
            $this->assertSame($other === $ability, $manager->can($other, $this->organization), "{$permission->value} and {$other}");
        }
        $this->assertFalse($manager->can('manageTeam', $this->organization), 'The team stays with owners.');
        $this->assertFalse($manager->can('managePayouts', $this->organization), 'Money stays with owners and finance.');
    }

    /**
     * @return array<string, array{ManagerPermission, string}>
     */
    public static function permissionAbilities(): array
    {
        return [
            'events' => [ManagerPermission::Events, 'manageEvents'],
            'refunds' => [ManagerPermission::Refunds, 'refundOrders'],
            'delete tickets' => [ManagerPermission::DeleteTickets, 'deleteTickets'],
            'message attendees' => [ManagerPermission::MessageAttendees, 'messageAttendees'],
            'promo codes' => [ManagerPermission::PromoCodes, 'managePromoCodes'],
            'scan tickets' => [ManagerPermission::CheckIn, 'useScanner'],
            'gates' => [ManagerPermission::Gates, 'manageGates'],
            'scanner assignments' => [ManagerPermission::ScannerAssignments, 'assignScanners'],
            'organizer details' => [ManagerPermission::OrganizationDetails, 'update'],
        ];
    }

    public function test_a_manager_with_events_access_edits_events(): void
    {
        $event = $this->order->event;
        $this->actingAs($this->manager)->get(route('organizer.events.create'))->assertForbidden();

        $this->grant([ManagerPermission::Events]);

        $this->get(route('organizer.events.create'))->assertOk();
        $this->get(route('organizer.events.edit', $event->ulid))->assertInertia(fn (Assert $page) => $page
            ->where('canManage', true)
            ->where('organization.permissions', ['events']));
        $this->post(route('organizer.events.cancel', $event->ulid), ['reason' => 'The venue flooded and cannot open.'])->assertSessionHasNoErrors();
        $this->assertSame('cancelled', $event->fresh()->status->value);
    }

    public function test_refund_access_shows_and_allows_refunds(): void
    {
        $this->actingAs($this->manager)->post(route('organizer.orders.refund', $this->order->ulid), ['type' => 'full', 'include_fees' => true, 'reason' => 'Buyer cannot attend'])->assertForbidden();

        $this->grant([ManagerPermission::Refunds]);

        $this->get(route('organizer.orders.show', $this->order->ulid))->assertInertia(fn (Assert $page) => $page->where('canRefund', true)->where('canDeleteTickets', false));
    }

    public function test_refunds_are_hidden_everywhere_while_switched_off(): void
    {
        config(['features.refunds' => false]);
        $this->grant([ManagerPermission::Refunds, ManagerPermission::Events]);

        $this->actingAs($this->owner)->get(route('organizer.orders.show', $this->order->ulid))
            ->assertInertia(fn (Assert $page) => $page->where('canRefund', false)->where('organization.features.refunds', false));
        $this->post(route('organizer.orders.refund', $this->order->ulid), ['type' => 'full', 'include_fees' => true, 'reason' => 'Buyer cannot attend'])->assertNotFound();

        $this->get(route('organizer.manager-access.index'))->assertInertia(fn (Assert $page) => $page
            ->where('permissions', fn ($permissions) => collect($permissions)->doesntContain('value', 'refunds'))
            ->where('managers.0.permissions', ['events']));
        $this->put(route('organizer.manager-access.update', $this->manager->id), ['permissions' => ['refunds']])->assertSessionHasErrors();

        // Saving other access keeps a Refunds permission given before, ready for when refunds return.
        $this->put(route('organizer.manager-access.update', $this->manager->id), ['permissions' => ['promo_codes']])->assertSessionHasNoErrors();
        $this->assertEqualsCanonicalizing(['refunds', 'promo_codes'], $this->freshManager()->organizations->first()->pivot->permissions);
    }

    public function test_a_manager_with_delete_access_deletes_directly_and_answers_requests(): void
    {
        Notification::fake();
        $this->grant([ManagerPermission::DeleteTickets]);
        $asker = $this->newManager('Karim Hossain', 'karim@example.com');

        $this->actingAs($asker)
            ->post(route('organizer.orders.tickets.deletion-requests.store', [$this->order->ulid, $this->ticket->ulid]), ['reason' => 'Paid twice'])
            ->assertSessionHasNoErrors();
        Notification::assertSentTo([$this->owner, $this->manager], TicketDeletionRequestedNotification::class);
        Notification::assertNotSentTo($asker, TicketDeletionRequestedNotification::class);

        $this->actingAs($this->manager)->get(route('organizer.orders.show', $this->order->ulid))
            ->assertInertia(fn (Assert $page) => $page->where('canDeleteTickets', true)->where('canRequestDeletion', false));
        $this->post(route('organizer.deletion-requests.approve', TicketDeletionRequest::sole()))->assertSessionHasNoErrors();
        $this->assertSoftDeleted($this->ticket);

        $second = $this->order->tickets()->sole();
        $this->delete(route('organizer.orders.tickets.destroy', [$this->order->ulid, $second->ulid]), ['reason' => 'Guest cancelled'])->assertSessionHasNoErrors();
        $this->assertSoftDeleted($second);
    }

    public function test_a_manager_scans_only_with_scan_access(): void
    {
        $event = $this->order->event;
        $event->update(['starts_at' => now()->subHour(), 'ends_at' => now()->addHours(3)]);

        $this->actingAs($this->manager)->postJson(route('organizer.check-in.scan', $event->ulid), ['code' => $this->ticket->number])->assertForbidden();
        $this->postJson(route('scan.devices.store'), ['name' => 'Office phone'])->assertForbidden();

        $this->grant([ManagerPermission::CheckIn]);

        $this->get(route('organizer.check-in.show', $event->ulid))->assertInertia(fn (Assert $page) => $page->where('canScan', true)->where('watchesOnly', false));
        $this->postJson(route('organizer.check-in.scan', $event->ulid), ['code' => $this->ticket->number])->assertOk();
    }

    public function test_changing_a_managers_role_clears_their_permissions(): void
    {
        $member = User::factory()->create();
        $this->organization->members()->attach($member, ['role' => OrganizationRole::Manager, 'permissions' => ['events']]);

        $this->actingAs($this->owner)->patch(route('organizer.team.members.update', $member->id), ['role' => 'finance'])->assertSessionHasNoErrors();
        $this->patch(route('organizer.team.members.update', $member->id), ['role' => 'manager'])->assertSessionHasNoErrors();

        $this->assertSame([], $member->fresh()->organizationPermissions($this->organization));
    }

    /**
     * @param  list<ManagerPermission>  $permissions
     */
    private function grant(array $permissions): void
    {
        $this->organization->members()->updateExistingPivot($this->manager->id, ['permissions' => array_map(fn (ManagerPermission $permission) => $permission->value, $permissions)]);
        $this->manager->unsetRelation('organizations');
    }

    private function freshManager(): User
    {
        return User::findOrFail($this->manager->id);
    }

    private function newManager(string $name, string $email): User
    {
        return ManagerAccounts::create($this->organization, ['name' => $name, 'email' => $email, 'phone' => null, 'password' => 'office-pass-42']);
    }
}
