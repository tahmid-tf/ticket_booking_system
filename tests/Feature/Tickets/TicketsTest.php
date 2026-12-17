<?php

namespace Tests\Feature\Tickets;

use App\Enums\TicketStatus;
use App\Mail\TicketsMail;
use App\Models\Event;
use App\Models\Organization;
use App\Models\Payment;
use App\Models\SmsLog;
use App\Models\Ticket;
use App\Models\TicketTransfer;
use App\Models\User;
use App\Support\PhoneNumber;
use App\Support\Tickets\TicketLinks;
use App\Support\Tickets\TicketPdf;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Mail;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\Feature\Checkout\BuildsCheckouts;
use Tests\TestCase;

class TicketsTest extends TestCase
{
    use BuildsCheckouts, IssuesTickets, RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        Mail::fake();
    }

    public function test_ticket_link_shows_a_printable_qr_code_and_barcode_by_default(): void
    {
        $ticket = $this->paidOrder()->tickets()->sole();

        $this->get(TicketLinks::ticket($ticket))->assertOk()->assertInertia(fn (Assert $page) => $page
            ->component('tickets/show')
            ->where('tickets.0.code', $ticket->qrPayload())
            ->where('tickets.0.short_code', $ticket->short_code));
    }

    public function test_ticket_link_with_a_wrong_token_is_not_found(): void
    {
        $ticket = $this->paidOrder()->tickets()->sole();

        $this->get(route('tickets.show', [$ticket, 'aaaaaaaaaaaa']))->assertNotFound();
        $this->get(route('tickets.pdf', [$ticket, 'aaaaaaaaaaaa']))->assertNotFound();
    }

    public function test_order_link_downloads_all_tickets_as_pdf(): void
    {
        $order = $this->paidOrder(2);

        $response = $this->get(TicketLinks::orderPdf($order))->assertOk()->assertHeader('Content-Type', 'application/pdf');

        $this->assertStringStartsWith('%PDF', $response->getContent());
    }

    public function test_ticket_link_downloads_that_ticket_as_pdf(): void
    {
        $ticket = $this->paidOrder(2)->tickets()->first();

        $response = $this->get(TicketLinks::ticketPdf($ticket))->assertOk()->assertHeader('Content-Type', 'application/pdf');

        $this->assertStringStartsWith('%PDF', $response->getContent());
    }

    public function test_ticket_pdf_shows_attendee_booking_and_organizer_details(): void
    {
        $ticket = $this->paidOrder()->tickets()->sole();
        $ticket->update(['holder_name' => 'Karim Ahmed', 'holder_phone' => '+8801811111111', 'holder_email' => null]);
        $ticket->orderItem->update(['unit_fee' => 6_300]);
        $ticket->event->organization->update(['name' => 'Dhaka Live', 'phone' => '+8801999999999', 'email' => 'hello@dhakalive.test']);

        $html = TicketPdf::html(collect([$ticket->fresh()]));

        foreach (['Karim Ahmed', '+8801811111111', 'rahim@example.com', 'Rahim Uddin', 'BDT 563', 'BDT 500', $ticket->order->reference, 'Dhaka Live', '+8801999999999', 'hello@dhakalive.test'] as $detail) {
            $this->assertStringContainsString(e($detail), $html);
        }
    }

    public function test_a_single_ticket_email_attaches_its_pdf(): void
    {
        $ticket = $this->paidOrder()->tickets()->sole();
        $mail = new TicketsMail($ticket->event, collect([$ticket]), $ticket->order->reference, TicketLinks::ticket($ticket));

        $this->assertStringStartsWith('%PDF', $mail->attachments()[0]->attachWith(fn ($path) => '', fn ($data) => $data()));
    }

    public function test_my_tickets_lists_tickets_after_proving_the_phone(): void
    {
        $order = $this->paidOrder(2);

        $this->get(route('tickets.index'))->assertInertia(fn (Assert $page) => $page->has('tickets', 0));

        $this->provePhone();

        $this->get(route('tickets.index'))->assertInertia(fn (Assert $page) => $page
            ->has('tickets', 2)
            ->where('tickets.0.order_reference', $order->reference));
    }

    public function test_a_proven_phone_without_tickets_is_told_so(): void
    {
        $this->paidOrder();

        $this->provePhone('01812345678');
        $this->get(route('tickets.index'))->assertInertia(fn (Assert $page) => $page
            ->has('tickets', 0)
            ->where('flash.info', __('No tickets available for :phone.', ['phone' => PhoneNumber::mask('+8801812345678')])));

        $this->provePhone();
        $this->get(route('tickets.index'))->assertInertia(fn (Assert $page) => $page->has('tickets', 1)->where('flash.info', null));
    }

    public function test_a_wrong_lookup_code_reveals_nothing(): void
    {
        $this->paidOrder();
        $this->post(route('tickets.find.send'), ['phone' => '01712345678']);

        $this->post(route('tickets.find.verify'), ['code' => '000000'])->assertSessionHasErrors('code');

        $this->get(route('tickets.index'))->assertInertia(fn (Assert $page) => $page->has('tickets', 0));
    }

    public function test_tickets_just_bought_in_this_browser_show_without_a_lookup(): void
    {
        $order = $this->buyThroughSandbox($this->onSaleEvent());

        $this->get(route('tickets.index'))->assertInertia(fn (Assert $page) => $page
            ->has('tickets', 1)
            ->where('tickets.0.order_reference', $order->reference));
    }

    public function test_refresh_hides_every_ticket_shown_in_this_browser(): void
    {
        $this->buyThroughSandbox($this->onSaleEvent());
        $this->provePhone();

        $this->delete(route('tickets.clear'))->assertRedirect(route('tickets.index'));

        $this->get(route('tickets.index'))->assertInertia(fn (Assert $page) => $page->has('tickets', 0)->has('phones', 0));
    }

    public function test_organizers_are_sent_from_my_tickets_to_their_dashboard(): void
    {
        $organizer = User::factory()->create();
        Organization::factory()->withMember(user: $organizer)->create();

        $this->actingAs($organizer)->get(route('tickets.index'))->assertRedirect(route('organizer.dashboard'));
    }

    public function test_transfer_voids_the_old_code_and_issues_a_new_ticket_to_the_recipient(): void
    {
        $ticket = $this->paidOrder()->tickets()->sole();
        $this->provePhone();

        $this->post(route('tickets.transfer', $ticket), ['name' => 'Salma Begum', 'phone' => '01812345678', 'email' => 'salma@example.com'])
            ->assertRedirect(route('tickets.index'));

        $this->assertSame(TicketStatus::Transferred, $ticket->fresh()->status);
        $newTicket = Ticket::where('holder_phone', '+8801812345678')->sole();
        $this->assertSame(TicketStatus::Valid, $newTicket->status);
        $this->assertNotSame($ticket->short_code, $newTicket->short_code);
        $this->assertTrue($newTicket->hasValidSignature($ticket->event->ticket_secret));
        $this->assertSame($newTicket->id, TicketTransfer::sole()->to_ticket_id);
        $this->assertStringContainsString('Rahim Uddin sent you a ticket', SmsLog::where('to', '+8801812345678')->sole()->message);

        $this->get(route('tickets.index'))->assertInertia(fn (Assert $page) => $page->has('tickets', 0));
    }

    public function test_seated_ticket_keeps_its_seat_when_transferred(): void
    {
        [$event, $seats] = $this->seatedEvent(2);
        $this->buyThroughSandboxSeats($event, [$seats[0]->id]);
        $ticket = Ticket::sole();

        $this->post(route('tickets.transfer', $ticket), ['name' => 'Salma Begum', 'phone' => '01812345678'])->assertSessionHasNoErrors();

        $this->assertSame($seats[0]->id, Ticket::where('status', TicketStatus::Valid)->sole()->seat_id);
    }

    public function test_someone_else_cannot_transfer_your_ticket(): void
    {
        $ticket = $this->paidOrder()->tickets()->sole();
        $this->provePhone('01999999999');

        $this->post(route('tickets.transfer', $ticket), ['name' => 'Thief', 'phone' => '01812345678'])->assertNotFound();

        $this->assertSame(TicketStatus::Valid, $ticket->fresh()->status);
    }

    public function test_tickets_cannot_be_transferred_after_the_event_starts(): void
    {
        $ticket = $this->paidOrder()->tickets()->sole();
        $this->provePhone();
        $this->travelTo($ticket->event->starts_at->copy()->addMinute());

        $this->post(route('tickets.transfer', $ticket), ['name' => 'Salma Begum', 'phone' => '01812345678'])->assertSessionHasErrors('phone');

        $this->assertSame(TicketStatus::Valid, $ticket->fresh()->status);
    }

    public function test_holder_can_resend_a_ticket(): void
    {
        $ticket = $this->paidOrder()->tickets()->sole();
        $this->provePhone();
        $before = SmsLog::count();

        $this->post(route('tickets.resend', $ticket))->assertSessionHas('success');

        $this->assertSame($before + 1, SmsLog::count());
        $this->assertStringContainsString($ticket->short_code, SmsLog::latest('id')->value('message'));
    }

    /**
     * @param  list<int>  $seatIds
     */
    private function buyThroughSandboxSeats(Event $event, array $seatIds): void
    {
        $this->holdTickets($event, seats: $seatIds);
        $order = $this->latestOrder();
        $this->fillDetails($order);
        $this->post(route('checkout.pay', $order), ['gateway' => 'bkash']);
        $this->completeSandboxPayment(Payment::sole());
    }
}
