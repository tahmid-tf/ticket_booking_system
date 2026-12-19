<?php

namespace Tests\Feature\Organizer;

use App\Enums\DeletionRequestStatus;
use App\Enums\OrganizationRole;
use App\Enums\TicketStatus;
use App\Models\Order;
use App\Models\Organization;
use App\Models\PayoutAccount;
use App\Models\Plan;
use App\Models\Subscription;
use App\Models\Ticket;
use App\Models\TicketDeletion;
use App\Models\TicketDeletionRequest;
use App\Models\User;
use App\Notifications\TicketDeletionRequestedNotification;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Notification;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\Feature\Tickets\IssuesTickets;
use Tests\TestCase;

class ManagerAccountsTest extends TestCase
{
    use IssuesTickets, RefreshDatabase;

    private Order $order;

    private Ticket $ticket;

    private Organization $organization;

    private User $owner;

    protected function setUp(): void
    {
        parent::setUp();
        Mail::fake();

        $this->order = $this->paidOrder(2);
        $this->ticket = $this->order->tickets()->orderBy('id')->first();
        $this->organization = $this->order->event->organization;
        $this->organization->update(['kyc_submitted_at' => now()]);
        PayoutAccount::factory()->for($this->organization)->create();
        Subscription::factory()->for($this->organization)->for(Plan::factory())->create();

        $this->owner = User::factory()->create(['name' => 'Olivia Owner', 'email' => 'owner@example.com']);
        $this->organization->members()->attach($this->owner, ['role' => OrganizationRole::Owner]);
    }

    public function test_owner_creates_a_manager_who_signs_in_to_the_organizer_dashboard(): void
    {
        $this->actingAs($this->owner)->post(route('organizer.team.managers.store'), [
            'name' => 'Nadia Rahman',
            'email' => 'Nadia@Example.com',
            'phone' => '01811111111',
            'password' => 'office-pass-42',
        ])->assertSessionHasNoErrors();

        $manager = $this->organization->managerAccounts()->sole();
        $this->assertSame('nadia@example.com', $manager->email);
        $this->assertSame(OrganizationRole::Manager, $manager->roleIn($this->organization));
        $this->assertSame([], $manager->organizationPermissions($this->organization), 'A new manager starts view only.');
        $this->assertFalse($this->organization->scannerAccounts()->exists());

        $this->get(route('organizer.team'))->assertInertia(fn (Assert $page) => $page
            ->component('organizer/team')
            ->where('managerAccounts.0.name', 'Nadia Rahman')
            ->where('managerAccounts.0.password', 'office-pass-42')
            ->has('scannerAccounts', 0));
        auth()->logout();

        $this->post(route('login.store'), ['login' => 'nadia@example.com', 'password' => 'office-pass-42'])
            ->assertRedirect(route('organizer.dashboard'));
        $this->get(route('organizer.dashboard'))->assertOk();
    }

    public function test_manager_details_are_validated(): void
    {
        $this->actingAs($this->owner)->post(route('organizer.team.managers.store'), [
            'name' => '',
            'email' => 'owner@example.com',
            'phone' => '12345',
            'password' => 'short',
        ])->assertSessionHasErrors(['name', 'email', 'phone', 'password']);

        $this->assertFalse($this->organization->managerAccounts()->exists());
    }

    public function test_only_owners_create_manager_accounts(): void
    {
        $this->actingAs($this->manager())->post(route('organizer.team.managers.store'), [
            'name' => 'Someone',
            'email' => 'someone@example.com',
            'password' => 'office-pass-42',
        ])->assertForbidden();

        $this->get(route('organizer.team'))->assertForbidden();
    }

    public function test_a_frozen_manager_cannot_sign_in_until_unfrozen(): void
    {
        $manager = $this->manager();

        $this->actingAs($this->owner)->post(route('organizer.team.accounts.freeze', $manager->id))->assertSessionHasNoErrors();
        auth()->logout();

        $this->post(route('login.store'), ['login' => $manager->email, 'password' => 'office-pass-42'])->assertSessionHasErrors('login');
        $this->assertGuest();

        $this->actingAs($this->owner)->delete(route('organizer.team.accounts.unfreeze', $manager->id));
        auth()->logout();

        $this->post(route('login.store'), ['login' => $manager->email, 'password' => 'office-pass-42']);
        $this->assertAuthenticatedAs($manager);
    }

    public function test_managers_see_everything_but_change_nothing(): void
    {
        config(['features.refunds' => true]);
        $this->actingAs($this->manager());
        $event = $this->order->event;

        $this->get(route('organizer.events.edit', $event->ulid))->assertOk()->assertInertia(fn (Assert $page) => $page->where('canManage', false));
        $this->post(route('organizer.events.cancel', $event->ulid))->assertForbidden();
        $this->get(route('organizer.events.create'))->assertForbidden();
        $this->get(route('organizer.details'))->assertOk()->assertInertia(fn (Assert $page) => $page->where('canManage', false));
        $this->post(route('organizer.details.update'), ['name' => 'Changed'])->assertForbidden();
        $this->get(route('organizer.orders.show', $this->order->ulid))->assertOk()
            ->assertInertia(fn (Assert $page) => $page->where('canDeleteTickets', false)->where('canRequestDeletion', true)->where('canRefund', false));
        $this->get(route('organizer.check-in.show', $event->ulid))->assertOk()
            ->assertInertia(fn (Assert $page) => $page->where('canScan', false)->where('watchesOnly', true));
        $this->postJson(route('organizer.check-in.scan', $event->ulid), ['number' => $this->ticket->number])->assertForbidden();
        $this->get(route('organizer.payouts.index'))->assertForbidden();

        $this->delete(route('organizer.orders.tickets.destroy', [$this->order->ulid, $this->ticket->ulid]), ['reason' => 'Duplicate'])->assertForbidden();
        $this->assertSame(TicketStatus::Valid, $this->ticket->fresh()->status);
    }

    public function test_manager_asks_to_delete_a_ticket_and_owners_are_emailed(): void
    {
        Notification::fake();

        $this->actingAs($this->manager())
            ->post(route('organizer.orders.tickets.deletion-requests.store', [$this->order->ulid, $this->ticket->ulid]), ['reason' => 'Guest paid twice'])
            ->assertSessionHasNoErrors();

        $request = TicketDeletionRequest::sole();
        $this->assertSame(DeletionRequestStatus::Pending, $request->status);
        $this->assertSame('Guest paid twice', $request->reason);
        $this->assertSame(TicketStatus::Valid, $this->ticket->fresh()->status, 'Nothing changes until an owner approves.');
        Notification::assertSentTo($this->owner, TicketDeletionRequestedNotification::class);

        $this->post(route('organizer.orders.tickets.deletion-requests.store', [$this->order->ulid, $this->ticket->ulid]), ['reason' => 'Again'])
            ->assertSessionHasErrors('reason');
        $this->assertSame(1, TicketDeletionRequest::count());

        $this->get(route('organizer.orders.index'))->assertInertia(fn (Assert $page) => $page
            ->where('orders.data.0.deletable_tickets.0.deletion_requested', true)
            ->where('orders.data.0.deletable_tickets.1.deletion_requested', false));
        $this->get(route('organizer.deletion-requests.index'))->assertInertia(fn (Assert $page) => $page
            ->where('canDecide', false)
            ->where('requests.data.0.ticket_number', $this->ticket->number)
            ->where('organization.pending_deletion_requests', 1));
        $this->post(route('organizer.deletion-requests.approve', $request))->assertForbidden();
    }

    public function test_owner_approves_a_request_and_the_ticket_is_deleted_with_the_managers_reason(): void
    {
        $request = $this->requestDeletion('Guest paid twice');

        $this->actingAs($this->owner)->post(route('organizer.deletion-requests.approve', $request))->assertSessionHasNoErrors();

        $this->assertSoftDeleted($this->ticket);
        $this->assertSame(TicketStatus::Void, Ticket::withTrashed()->find($this->ticket->id)->status);
        $deletion = TicketDeletion::sole();
        $this->assertSame('Olivia Owner', $deletion->deleted_by_name);
        $this->assertSame('Requested by Nadia Rahman: Guest paid twice', $deletion->reason);
        $this->assertSame(DeletionRequestStatus::Approved, $request->fresh()->status);
        $this->assertSame($deletion->id, $request->fresh()->ticket_deletion_id);

        $this->post(route('organizer.deletion-requests.approve', $request))->assertSessionHasErrors(['request' => 'This request was already answered.']);
        $this->assertSame(1, TicketDeletion::count());
    }

    public function test_owner_rejects_a_request_and_the_ticket_keeps_working(): void
    {
        $request = $this->requestDeletion('Guest paid twice');

        $this->actingAs($this->owner)->post(route('organizer.deletion-requests.reject', $request), ['note' => 'They paid once'])->assertSessionHasNoErrors();

        $this->assertSame(TicketStatus::Valid, $this->ticket->fresh()->status);
        $this->assertSame(DeletionRequestStatus::Rejected, $request->fresh()->status);
        $this->assertSame('They paid once', $request->fresh()->decision_note);
        $this->assertSame(0, TicketDeletion::count());
    }

    public function test_requests_stay_inside_their_organization(): void
    {
        $request = $this->requestDeletion('Guest paid twice');
        $otherOwner = User::factory()->create();
        Organization::factory()->onboarded()->withMember(OrganizationRole::Owner, $otherOwner)->create();

        $this->actingAs($otherOwner)->post(route('organizer.deletion-requests.approve', $request))->assertNotFound();
        $this->assertSame(TicketStatus::Valid, $this->ticket->fresh()->status);
    }

    private function manager(): User
    {
        $manager = $this->organization->managerAccounts()->first();

        if ($manager !== null) {
            return $manager;
        }

        $this->actingAs($this->owner)->post(route('organizer.team.managers.store'), [
            'name' => 'Nadia Rahman',
            'email' => 'nadia@example.com',
            'password' => 'office-pass-42',
        ])->assertSessionHasNoErrors();
        auth()->logout();

        return $this->organization->managerAccounts()->sole();
    }

    private function requestDeletion(string $reason): TicketDeletionRequest
    {
        Notification::fake();
        $this->actingAs($this->manager())
            ->post(route('organizer.orders.tickets.deletion-requests.store', [$this->order->ulid, $this->ticket->ulid]), ['reason' => $reason])
            ->assertSessionHasNoErrors();
        auth()->logout();

        return TicketDeletionRequest::sole();
    }
}
