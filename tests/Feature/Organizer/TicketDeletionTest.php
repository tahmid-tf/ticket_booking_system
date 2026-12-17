<?php

namespace Tests\Feature\Organizer;

use App\Enums\OrganizationRole;
use App\Enums\ScanResult;
use App\Enums\TicketStatus;
use App\Models\Order;
use App\Models\PayoutAccount;
use App\Models\Plan;
use App\Models\ScanLog;
use App\Models\ScannerDevice;
use App\Models\Subscription;
use App\Models\Ticket;
use App\Models\TicketDeletion;
use App\Models\TicketRestoration;
use App\Models\User;
use Illuminate\Database\QueryException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Str;
use Illuminate\Testing\TestResponse;
use Inertia\Testing\AssertableInertia as Assert;
use LogicException;
use Tests\Feature\Tickets\IssuesTickets;
use Tests\TestCase;

class TicketDeletionTest extends TestCase
{
    use IssuesTickets, RefreshDatabase;

    private Order $order;

    private Ticket $ticket;

    private User $manager;

    protected function setUp(): void
    {
        parent::setUp();
        Mail::fake();

        $this->order = $this->paidOrder(2);
        $this->ticket = $this->order->tickets()->orderBy('id')->first();

        $organization = $this->order->event->organization;
        $organization->update(['kyc_submitted_at' => now()]);
        PayoutAccount::factory()->for($organization)->create();
        Subscription::factory()->for($organization)->for(Plan::factory())->create();

        $this->manager = $this->member(OrganizationRole::Manager, 'Nadia Manager');
    }

    public function test_deleting_a_ticket_voids_it_restocks_and_logs_the_reason(): void
    {
        $this->deleteTicket('Duplicate entry')->assertSessionHasNoErrors();

        $this->assertSame(TicketStatus::Void, $this->ticket->fresh()->status);
        $this->assertSame(TicketStatus::Valid, $this->order->tickets()->sole()->status, 'Only the chosen ticket is deleted.');
        $this->assertSame(1, $this->ticket->ticketType->fresh()->quantity_sold);

        $deletion = TicketDeletion::sole();
        $this->assertSame('Duplicate entry', $deletion->reason);
        $this->assertSame('Nadia Manager', $deletion->deleted_by_name);
        $this->assertSame($this->ticket->number, $deletion->ticket_number);
        $this->assertSame('Rahim Uddin', $deletion->holder_name);
        $this->assertSame($this->order->reference, $deletion->order_reference);
    }

    public function test_a_deleted_ticket_is_soft_deleted_and_scanners_see_it_as_void(): void
    {
        $this->deleteTicket('Duplicate entry');

        $this->assertSoftDeleted($this->ticket);
        $this->assertNull(Ticket::find($this->ticket->id));

        $this->app['auth']->forgetGuards();
        $device = ScannerDevice::create(['organization_id' => $this->order->organization_id, 'name' => 'Gate phone']);
        $token = $device->createToken('scanner', ['scan'])->plainTextToken;

        $manifest = $this->withToken($token)->getJson(route('api.scanner.manifest', $this->order->event->ulid))->assertOk();
        $this->assertSame('void', collect($manifest->json('tickets'))->firstWhere('u', $this->ticket->ulid)['st'], 'Offline scanners must learn the ticket is gone.');

        $this->withToken($token)
            ->postJson(route('api.scanner.sync', $this->order->event->ulid), ['scans' => [['ulid' => strtolower((string) Str::ulid()), 'code' => $this->ticket->qrPayload(), 'scanned_at' => now()->toIso8601String(), 'offline' => false]]])
            ->assertJsonPath('results.0.result', 'void');
    }

    public function test_a_ticket_with_a_successful_scan_cannot_be_deleted_even_if_its_status_says_valid(): void
    {
        ScanLog::create(['ulid' => strtolower((string) Str::ulid()), 'event_id' => $this->ticket->event_id, 'ticket_id' => $this->ticket->id, 'scanned_code' => $this->ticket->short_code, 'result' => ScanResult::Valid, 'was_offline' => true, 'scanned_at' => now()]);

        $this->deleteTicket('Sneaky')->assertSessionHasErrors('reason');

        $this->assertNotSoftDeleted($this->ticket);
        $this->assertSame(0, TicketDeletion::count());
    }

    public function test_a_deleted_ticket_can_be_restored_with_a_reason(): void
    {
        $this->deleteTicket('Duplicate entry');

        $this->actingAs($this->manager)
            ->post(route('organizer.deleted-tickets.restore', TicketDeletion::sole()), ['reason' => 'Deleted by mistake'])
            ->assertSessionHasNoErrors();

        $ticket = $this->ticket->fresh();
        $this->assertNotSoftDeleted($ticket);
        $this->assertSame(TicketStatus::Valid, $ticket->status);
        $this->assertSame(2, $ticket->ticketType->quantity_sold);

        $restoration = TicketRestoration::sole();
        $this->assertSame('Deleted by mistake', $restoration->reason);
        $this->assertSame('Nadia Manager', $restoration->restored_by_name);

        $this->actingAs($this->manager)->get(route('organizer.deleted-tickets.index'))->assertInertia(fn (Assert $page) => $page
            ->where('deletions.data.0.restoration.reason', 'Deleted by mistake')
            ->where('deletions.data.0.restoration.by', 'Nadia Manager'));
    }

    public function test_a_deletion_can_only_be_restored_once(): void
    {
        $this->deleteTicket('Duplicate entry');
        $deletion = TicketDeletion::sole();

        $this->actingAs($this->manager)->post(route('organizer.deleted-tickets.restore', $deletion), ['reason' => 'Mistake']);
        $this->actingAs($this->manager)->post(route('organizer.deleted-tickets.restore', $deletion), ['reason' => 'Again'])->assertSessionHasErrors('reason');

        $this->assertSame(1, TicketRestoration::count());
    }

    public function test_a_ticket_cannot_be_restored_when_its_place_was_sold_again(): void
    {
        $this->deleteTicket('Guest cancelled');
        $this->ticket->ticketType->update(['quantity' => 1]);

        $this->actingAs($this->manager)
            ->post(route('organizer.deleted-tickets.restore', TicketDeletion::sole()), ['reason' => 'Changed mind'])
            ->assertSessionHasErrors('reason');

        $this->assertSoftDeleted($this->ticket);
        $this->assertSame(0, TicketRestoration::count());
    }

    public function test_finance_members_cannot_restore_tickets(): void
    {
        $this->deleteTicket('Duplicate entry');

        $this->actingAs($this->member(OrganizationRole::Finance, 'Finance Person'))
            ->post(route('organizer.deleted-tickets.restore', TicketDeletion::sole()), ['reason' => 'No'])
            ->assertForbidden();

        $this->assertSoftDeleted($this->ticket);
    }

    public function test_the_orders_list_offers_only_tickets_that_can_be_deleted(): void
    {
        $this->order->tickets()->orderBy('id')->get()[1]->update(['status' => TicketStatus::Used, 'checked_in_at' => now()]);

        $this->actingAs($this->manager)->get(route('organizer.orders.index'))->assertInertia(fn (Assert $page) => $page
            ->where('canDeleteTickets', true)
            ->has('orders.data.0.deletable_tickets', 1)
            ->where('orders.data.0.deletable_tickets.0.ulid', $this->ticket->ulid));
    }

    public function test_the_orders_list_shows_ticket_numbers_and_marks_deleted_ones(): void
    {
        $this->deleteTicket('Duplicate entry');
        $kept = $this->order->tickets()->sole();

        $this->actingAs($this->manager)->get(route('organizer.orders.index'))->assertInertia(fn (Assert $page) => $page
            ->where('orders.data.0.ticket_numbers', [
                ['number' => $this->ticket->number, 'status' => 'deleted'],
                ['number' => $kept->number, 'status' => 'valid'],
            ])
            ->has('orders.data.0.deletable_tickets', 1));
    }

    public function test_the_orders_list_filters_to_orders_with_deleted_tickets(): void
    {
        $untouched = $this->paidOrder();
        $untouched->update(['organization_id' => $this->order->organization_id]);
        $this->deleteTicket('Duplicate entry');

        $this->actingAs($this->manager)->get(route('organizer.orders.index', ['tickets' => 'deleted']))->assertInertia(fn (Assert $page) => $page
            ->has('orders.data', 1)
            ->where('orders.data.0.ulid', $this->order->ulid)
            ->where('filters.tickets', 'deleted'));

        $this->actingAs($this->manager)->get(route('organizer.orders.index'))->assertInertia(fn (Assert $page) => $page->has('orders.data', 2));
    }

    public function test_restoration_records_cannot_be_changed_or_removed(): void
    {
        $this->deleteTicket('Duplicate entry');
        $this->actingAs($this->manager)->post(route('organizer.deleted-tickets.restore', TicketDeletion::sole()), ['reason' => 'Mistake']);
        $restoration = TicketRestoration::sole();

        $this->assertThrows(fn () => $restoration->update(['reason' => 'Changed']), LogicException::class);
        $this->assertThrows(fn () => DB::table('ticket_restorations')->delete(), QueryException::class);

        $this->assertSame('Mistake', TicketRestoration::sole()->reason);
    }

    public function test_a_reason_is_required(): void
    {
        $this->deleteTicket('')->assertSessionHasErrors('reason');

        $this->assertSame(TicketStatus::Valid, $this->ticket->fresh()->status);
        $this->assertSame(0, TicketDeletion::count());
    }

    public function test_a_checked_in_ticket_cannot_be_deleted(): void
    {
        $this->ticket->update(['status' => TicketStatus::Used, 'checked_in_at' => now()]);

        $this->deleteTicket('Too late')->assertSessionHasErrors('reason');

        $this->assertSame(TicketStatus::Used, $this->ticket->fresh()->status);
        $this->assertSame(0, TicketDeletion::count());
    }

    public function test_finance_members_cannot_delete_tickets_but_can_read_the_log(): void
    {
        $finance = $this->member(OrganizationRole::Finance, 'Finance Person');

        $this->actingAs($finance)
            ->delete(route('organizer.orders.tickets.destroy', [$this->order->ulid, $this->ticket->ulid]), ['reason' => 'No'])
            ->assertForbidden();

        $this->actingAs($finance)->get(route('organizer.deleted-tickets.index'))->assertOk();
    }

    public function test_a_ticket_from_another_order_is_not_found(): void
    {
        $other = $this->paidOrder()->tickets()->sole();

        $this->actingAs($this->manager)
            ->delete(route('organizer.orders.tickets.destroy', [$this->order->ulid, $other->ulid]), ['reason' => 'Wrong order'])
            ->assertNotFound();

        $this->assertSame(TicketStatus::Valid, $other->fresh()->status);
    }

    public function test_the_log_lists_deletions_and_the_order_shows_the_reason(): void
    {
        $this->deleteTicket('Guest cancelled');

        $this->actingAs($this->manager)->get(route('organizer.deleted-tickets.index'))->assertInertia(fn (Assert $page) => $page
            ->component('organizer/deleted-tickets/index')
            ->where('deletions.data.0.ticket_number', $this->ticket->number)
            ->where('deletions.data.0.reason', 'Guest cancelled')
            ->where('deletions.data.0.deleted_by', 'Nadia Manager')
            ->where('deletions.data.0.order_ulid', $this->order->ulid));

        $this->actingAs($this->manager)->get(route('organizer.orders.show', $this->order->ulid))->assertInertia(fn (Assert $page) => $page
            ->where('order.tickets.0.deletion.reason', 'Guest cancelled')
            ->where('canDeleteTickets', true));
    }

    public function test_the_log_only_shows_this_organizations_deletions(): void
    {
        $this->deleteTicket('Ours');
        $otherOrganization = $this->paidOrder()->event->organization;
        TicketDeletion::create(['organization_id' => $otherOrganization->id, 'deleted_by_name' => 'Someone', 'event_title' => 'Other', 'order_reference' => 'ZZZZZZZZ', 'ticket_number' => 'X-1', 'reason' => 'Theirs']);

        $this->actingAs($this->manager)->get(route('organizer.deleted-tickets.index'))->assertInertia(fn (Assert $page) => $page
            ->has('deletions.data', 1)
            ->where('deletions.data.0.reason', 'Ours'));
    }

    public function test_deletion_records_cannot_be_changed_or_removed(): void
    {
        $this->deleteTicket('Duplicate entry');
        $deletion = TicketDeletion::sole();

        $this->assertThrows(fn () => $deletion->update(['reason' => 'Changed']), LogicException::class);
        $this->assertThrows(fn () => $deletion->delete(), LogicException::class);
        $this->assertThrows(fn () => DB::table('ticket_deletions')->update(['reason' => 'Changed']), QueryException::class);
        $this->assertThrows(fn () => DB::table('ticket_deletions')->delete(), QueryException::class);

        $this->assertSame('Duplicate entry', TicketDeletion::sole()->reason);
    }

    private function deleteTicket(string $reason): TestResponse
    {
        return $this->actingAs($this->manager)
            ->from(route('organizer.orders.show', $this->order->ulid))
            ->delete(route('organizer.orders.tickets.destroy', [$this->order->ulid, $this->ticket->ulid]), ['reason' => $reason]);
    }

    private function member(OrganizationRole $role, string $name): User
    {
        $user = User::factory()->create(['name' => $name]);
        $this->order->event->organization->members()->attach($user, ['role' => $role]);

        return $user;
    }
}
