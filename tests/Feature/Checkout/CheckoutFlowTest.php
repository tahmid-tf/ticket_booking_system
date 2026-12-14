<?php

namespace Tests\Feature\Checkout;

use App\Enums\DiscountType;
use App\Enums\LedgerEntryType;
use App\Enums\OrderStatus;
use App\Enums\PaymentStatus;
use App\Enums\TicketStatus;
use App\Events\SeatsChanged;
use App\Models\AttendeeAnswer;
use App\Models\EventQuestion;
use App\Models\InventoryHold;
use App\Models\LedgerEntry;
use App\Models\Payment;
use App\Models\PromoCode;
use App\Models\TicketType;
use App\Support\Checkout\Inventory;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Event;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\TestCase;

class CheckoutFlowTest extends TestCase
{
    use BuildsCheckouts, RefreshDatabase;

    public function test_guest_buys_tickets_through_the_sandbox_gateway(): void
    {
        $event = $this->onSaleEvent();
        $ticketType = $event->ticketTypes->first();

        $this->holdTickets($event, [$ticketType->id => 2])->assertRedirect();
        $order = $this->latestOrder();
        $this->assertSame(2, $ticketType->fresh()->quantity_held);

        $this->get(route('checkout.show', $order))->assertInertia(fn (Assert $page) => $page
            ->component('checkout/show')
            ->where('order.ticket_count', 2)
            ->where('order.total', $order->fresh()->total));

        $this->fillDetails($order)->assertRedirect(route('checkout.show', $order));
        $response = $this->post(route('checkout.pay', $order), ['gateway' => 'bkash']);

        $payment = Payment::sole();
        $this->assertSame(PaymentStatus::Initiated, $payment->status);
        $response->assertRedirect(route('payments.sandbox.show', $payment->gateway_payment_id));

        $returnUrl = $this->post(route('payments.sandbox.complete', $payment->gateway_payment_id), ['outcome' => 'pay'])->headers->get('Location');
        $this->get($returnUrl)->assertRedirect(route('orders.show', $order));

        $order->refresh();
        $this->assertSame(OrderStatus::Paid, $order->status);
        $this->assertSame(PaymentStatus::Succeeded, $payment->fresh()->status);
        $this->assertSame(2, $order->tickets()->where('status', TicketStatus::Valid)->count());
        $this->assertSame(['Rahim Uddin', 'Rahim Uddin'], $order->tickets()->pluck('holder_name')->all());
        $this->assertTrue($order->tickets->every(fn ($ticket) => $ticket->hasValidSignature($event->ticket_secret)), 'Issued tickets must verify offline.');
        $this->assertSame(0, $ticketType->fresh()->quantity_held);
        $this->assertSame(2, $ticketType->fresh()->quantity_sold);
        $this->assertSame(0, InventoryHold::count());
        $this->assertSame($order->organizer_net, (int) LedgerEntry::where('order_id', $order->id)->sum('amount'));
        $this->assertSame(100_000, LedgerEntry::where('order_id', $order->id)->where('type', LedgerEntryType::Sale)->value('amount'));

        $this->get(route('orders.show', $order))->assertInertia(fn (Assert $page) => $page
            ->component('checkout/success')
            ->where('order.status', 'paid')
            ->has('order.tickets', 2));
    }

    public function test_cancelling_at_the_gateway_keeps_the_hold_for_another_try(): void
    {
        $event = $this->onSaleEvent();
        $this->holdTickets($event, [$event->ticketTypes->first()->id => 1]);
        $order = $this->latestOrder();
        $this->fillDetails($order);
        $this->post(route('checkout.pay', $order), ['gateway' => 'eps']);

        $returnUrl = $this->post(route('payments.sandbox.complete', Payment::sole()->gateway_payment_id), ['outcome' => 'cancel'])->headers->get('Location');

        $this->get($returnUrl)->assertRedirect(route('checkout.show', $order));
        $this->assertSame(OrderStatus::Pending, $order->fresh()->status);
        $this->assertSame(PaymentStatus::Cancelled, Payment::sole()->status);
        $this->assertSame(1, InventoryHold::count());
    }

    public function test_holding_more_than_remain_is_refused(): void
    {
        $event = $this->onSaleEvent(ticketAttributes: ['quantity' => 3]);
        $ticketType = $event->ticketTypes->first();
        $ticketType->update(['quantity_sold' => 2]);

        $this->holdTickets($event, [$ticketType->id => 2])->assertSessionHas('error');

        $this->assertSame(0, InventoryHold::count());
        $this->assertSame(0, $ticketType->fresh()->quantity_held);
    }

    public function test_holding_more_than_the_per_order_limit_is_refused(): void
    {
        $event = $this->onSaleEvent(ticketAttributes: ['max_per_order' => 4]);

        $this->holdTickets($event, [$event->ticketTypes->first()->id => 5])->assertSessionHas('error');

        $this->assertSame(0, InventoryHold::count());
    }

    public function test_tickets_of_another_event_cannot_be_held(): void
    {
        $event = $this->onSaleEvent();
        $other = $this->onSaleEvent();

        $this->holdTickets($event, [$other->ticketTypes->first()->id => 1])->assertSessionHas('error');

        $this->assertSame(0, InventoryHold::count());
    }

    public function test_events_not_on_sale_cannot_be_held(): void
    {
        $event = $this->onSaleEvent(['sales_end_at' => now()->subHour()]);

        $this->holdTickets($event, [$event->ticketTypes->first()->id => 1])->assertSessionHas('error');

        $this->assertSame(0, InventoryHold::count());
    }

    public function test_a_seat_cannot_be_held_twice(): void
    {
        [$event, $seats] = $this->seatedEvent();

        $this->holdTickets($event, seats: [$seats[0]->id, $seats[1]->id])->assertRedirect(route('checkout.show', $this->latestOrder()));
        $first = $this->latestOrder();

        $this->flushSession();
        $this->holdTickets($event, seats: [$seats[1]->id])->assertSessionHas('error');

        $this->assertSame(2, InventoryHold::count());
        $this->assertSame([$first->id], InventoryHold::distinct()->pluck('order_id')->all());
    }

    public function test_seat_picker_lists_taken_seats(): void
    {
        [$event, $seats] = $this->seatedEvent();
        $this->holdTickets($event, seats: [$seats[2]->id]);
        $this->flushSession();

        $this->get(route('events.seats', $event))->assertInertia(fn (Assert $page) => $page
            ->component('events/seats')
            ->has('seats', 4)
            ->where('taken', [$seats[2]->id]));
    }

    public function test_holding_and_releasing_seats_tells_open_seat_pickers(): void
    {
        [$event, $seats] = $this->seatedEvent();
        Event::fake([SeatsChanged::class]);

        $this->holdTickets($event, seats: [$seats[0]->id]);
        app(Inventory::class)->release($this->latestOrder());

        Event::assertDispatchedTimes(SeatsChanged::class, 2);
        Event::assertDispatched(SeatsChanged::class, fn (SeatsChanged $changed) => $changed->broadcastOn()->name === "event.{$event->ulid}.seats");
    }

    public function test_general_admission_holds_broadcast_nothing(): void
    {
        $event = $this->onSaleEvent();
        Event::fake([SeatsChanged::class]);

        $this->holdTickets($event, [$event->ticketTypes->first()->id => 2]);
        app(Inventory::class)->release($this->latestOrder());

        Event::assertNotDispatched(SeatsChanged::class);
    }

    public function test_expired_holds_are_released_by_the_scheduler(): void
    {
        $event = $this->onSaleEvent();
        $ticketType = $event->ticketTypes->first();
        $this->holdTickets($event, [$ticketType->id => 3]);
        $order = $this->latestOrder();

        $this->travel(Inventory::HOLD_MINUTES + 1)->minutes();
        $this->artisan('holds:release')->assertSuccessful();

        $this->assertSame(OrderStatus::Cancelled, $order->fresh()->status);
        $this->assertSame(0, $ticketType->fresh()->quantity_held);
        $this->assertSame(0, InventoryHold::count());
    }

    public function test_an_expired_checkout_cannot_be_paid(): void
    {
        $event = $this->onSaleEvent();
        $this->holdTickets($event, [$event->ticketTypes->first()->id => 1]);
        $order = $this->latestOrder();
        $this->fillDetails($order);

        $this->travel(Inventory::HOLD_MINUTES + 1)->minutes();

        $this->post(route('checkout.pay', $order), ['gateway' => 'bkash'])->assertRedirect(route('orders.show', $order));
        $this->assertSame(0, Payment::count());
        $this->assertSame(OrderStatus::Cancelled, $order->fresh()->status);
    }

    public function test_another_browser_cannot_open_the_checkout(): void
    {
        $event = $this->onSaleEvent();
        $this->holdTickets($event, [$event->ticketTypes->first()->id => 1]);
        $order = $this->latestOrder();

        $this->flushSession();

        $this->get(route('checkout.show', $order))->assertNotFound();
        $this->get(route('orders.show', $order))->assertNotFound();
        $this->fillDetails($order)->assertNotFound();
    }

    public function test_promo_code_discounts_the_order(): void
    {
        $event = $this->onSaleEvent();
        PromoCode::create(['event_id' => $event->id, 'code' => 'EID20', 'discount_type' => DiscountType::Percent, 'discount_value' => 2000, 'is_active' => true]);
        $this->holdTickets($event, [$event->ticketTypes->first()->id => 2]);
        $order = $this->latestOrder();
        $totalBefore = $order->fresh()->total;

        $this->post(route('checkout.promo', $order), ['code' => 'eid20'])->assertSessionHasNoErrors();

        $order->refresh();
        $this->assertSame(20_000, $order->discount);
        $this->assertLessThan($totalBefore, $order->total);
        $this->get(route('checkout.show', $order))->assertInertia(fn (Assert $page) => $page
            ->where('order.promo_discount', ['type' => 'percent', 'value' => 2000])
            ->where('order.lines.0.unit_discount', 10_000));
    }

    public function test_unknown_promo_code_is_rejected(): void
    {
        $event = $this->onSaleEvent();
        $this->holdTickets($event, [$event->ticketTypes->first()->id => 1]);
        $order = $this->latestOrder();

        $this->post(route('checkout.promo', $order), ['code' => 'NOPE'])->assertSessionHasErrors('code');
        $this->assertSame(0, $order->fresh()->discount);
    }

    public function test_high_demand_events_require_a_verified_phone_before_payment(): void
    {
        $event = $this->onSaleEvent(['requires_phone_otp' => true]);
        $this->holdTickets($event, [$event->ticketTypes->first()->id => 1]);
        $order = $this->latestOrder();
        $this->fillDetails($order);

        $this->post(route('checkout.pay', $order), ['gateway' => 'bkash'])->assertSessionHas('error');
        $this->assertSame(0, Payment::count());

        $this->post(route('checkout.otp.send', $order))->assertSessionHasNoErrors();
        $this->post(route('checkout.otp.verify', $order), ['code' => $this->lastSmsCode()])->assertSessionHasNoErrors();

        $this->post(route('checkout.pay', $order), ['gateway' => 'bkash']);
        $this->assertSame(1, Payment::count());
    }

    public function test_attendee_names_and_answers_end_up_on_the_tickets(): void
    {
        $event = $this->onSaleEvent(['requires_attendee_names' => true]);
        $question = EventQuestion::create(['event_id' => $event->id, 'label' => 'T-shirt size', 'type' => 'select', 'options' => ['S', 'M', 'L'], 'is_required' => true, 'per_attendee' => true, 'sort_order' => 0]);
        TicketType::whereKey($event->ticketTypes->first()->id)->update(['price' => 0]);
        $this->holdTickets($event, [$event->ticketTypes->first()->id => 2]);
        $order = $this->latestOrder();

        $this->fillDetails($order, ['attendees' => ['Karim'], 'answers' => []])->assertSessionHasErrors(['attendees', 'answers.attendees.0.'.$question->id]);

        $this->fillDetails($order, [
            'attendees' => ['Karim', 'Salma'],
            'answers' => ['attendees' => [[$question->id => 'M'], [$question->id => 'S']]],
        ])->assertSessionHasNoErrors();

        $this->post(route('checkout.pay', $order))->assertRedirect(route('orders.show', $order));

        $tickets = $order->tickets()->orderBy('id')->get();
        $this->assertSame(['Karim', 'Salma'], $tickets->pluck('holder_name')->all());
        $this->assertSame(['M', 'S'], $tickets->map(fn ($ticket) => AttendeeAnswer::where('ticket_id', $ticket->id)->value('answer'))->all());
    }

    public function test_free_orders_are_issued_without_a_payment(): void
    {
        $event = $this->onSaleEvent(ticketAttributes: ['price' => 0]);
        $this->holdTickets($event, [$event->ticketTypes->first()->id => 1]);
        $order = $this->latestOrder();
        $this->fillDetails($order);

        $this->post(route('checkout.pay', $order))->assertRedirect(route('orders.show', $order));

        $this->assertSame(OrderStatus::Paid, $order->fresh()->status);
        $this->assertSame(0, Payment::count());
        $this->assertSame(1, $order->tickets()->count());
    }

    public function test_buyer_can_release_their_hold(): void
    {
        $event = $this->onSaleEvent();
        $ticketType = $event->ticketTypes->first();
        $this->holdTickets($event, [$ticketType->id => 2]);

        $this->delete(route('checkout.cancel', $this->latestOrder()))->assertRedirect(route('events.show', $event->slug));

        $this->assertSame(0, $ticketType->fresh()->quantity_held);
        $this->assertSame(OrderStatus::Cancelled, $this->latestOrder()->status);
    }
}
