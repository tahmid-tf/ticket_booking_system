<?php

namespace Tests\Feature\Tickets;

use App\Enums\TicketStatus;
use App\Enums\TransferPolicy;
use App\Models\Ticket;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Mail;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\TestCase;

class TransferPolicyTest extends TestCase
{
    use IssuesTickets, RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        Mail::fake();
    }

    public function test_transfers_can_be_turned_off_by_the_organizer(): void
    {
        $ticket = $this->paidOrder(eventAttributes: ['transfer_policy' => TransferPolicy::Disabled])->tickets()->sole();
        $this->provePhone();

        $this->post(route('tickets.transfer', $ticket), ['name' => 'Salma Begum', 'phone' => '01812345678'])
            ->assertSessionHasErrors(['phone' => 'The organizer has turned off transfers for this event.']);

        $this->assertSame(TicketStatus::Valid, $ticket->fresh()->status);
        $this->get(route('tickets.index'))->assertInertia(fn (Assert $page) => $page
            ->where('tickets.0.can_transfer', false)
            ->where('tickets.0.transfer_blocked', 'The organizer has turned off transfers for this event.'));
    }

    public function test_tickets_cannot_be_transferred_while_the_feature_is_off(): void
    {
        config(['features.ticket_transfers' => false]);
        $ticket = $this->paidOrder()->tickets()->sole();
        $this->provePhone();

        $this->post(route('tickets.transfer', $ticket), ['name' => 'Salma Begum', 'phone' => '01812345678'])->assertNotFound();

        $this->assertSame(TicketStatus::Valid, $ticket->fresh()->status);
        $this->get(route('tickets.index'))->assertInertia(fn (Assert $page) => $page
            ->where('tickets.0.can_transfer', false)
            ->where('tickets.0.transfer_blocked', null));
    }

    public function test_a_once_policy_allows_one_transfer_and_no_more(): void
    {
        $ticket = $this->paidOrder(eventAttributes: ['transfer_policy' => TransferPolicy::Once])->tickets()->sole();
        $this->provePhone();

        $this->post(route('tickets.transfer', $ticket), ['name' => 'Salma Begum', 'phone' => '01812345678'])->assertSessionHasNoErrors();
        $received = Ticket::where('status', TicketStatus::Valid)->sole();
        $this->assertSame(1, $received->transfer_count);

        $this->flushSession();
        $this->provePhone('01812345678');

        $this->post(route('tickets.transfer', $received), ['name' => 'Karim Ahmed', 'phone' => '01912345678'])
            ->assertSessionHasErrors(['phone' => 'This ticket has already been transferred once, the most this event allows.']);
        $this->assertSame(TicketStatus::Valid, $received->fresh()->status);
    }
}
