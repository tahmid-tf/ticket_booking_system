<?php

namespace Tests\Feature\Checkout;

use App\Models\Event;
use App\Models\Order;
use App\Models\Organization;
use App\Models\Payment;
use App\Models\Seat;
use App\Models\SeatMap;
use App\Models\SmsLog;
use App\Models\TicketType;
use App\Models\Venue;
use Illuminate\Support\Collection;
use Illuminate\Testing\TestResponse;

trait BuildsCheckouts
{
    /**
     * A published, on-sale general admission event with one 500 taka ticket type.
     *
     * @param  array<string, mixed>  $attributes
     * @param  array<string, mixed>  $ticketAttributes
     */
    protected function onSaleEvent(array $attributes = [], array $ticketAttributes = []): Event
    {
        $event = Event::factory()->published()->for(Organization::factory()->verified())->create($attributes);
        TicketType::factory()->for($event)->create(['price' => 50_000, 'quantity' => 100, 'max_per_order' => 10, ...$ticketAttributes]);

        return $event->fresh();
    }

    /**
     * A seated event: one row of seats in a single "standard" zone.
     *
     * @return array{Event, Collection<int, Seat>}
     */
    protected function seatedEvent(int $seatCount = 4): array
    {
        $seatMap = SeatMap::create([
            'venue_id' => Venue::factory()->create()->id,
            'name' => 'Hall',
            'layout' => ['width' => 400, 'height' => 300, 'zones' => [['key' => 'standard', 'name' => 'Standard', 'color' => '#2563eb']]],
            'seat_count' => $seatCount,
        ]);
        $section = $seatMap->sections()->create(['name' => 'A', 'price_zone' => 'standard']);
        $seats = collect(range(1, $seatCount))->map(fn (int $number) => $section->seats()->create([
            'seat_map_id' => $seatMap->id, 'row' => 'A', 'number' => $number, 'label' => "A{$number}", 'x' => $number * 30, 'y' => 50, 'price_zone' => 'standard',
        ]));

        $event = $this->onSaleEvent(['seat_map_id' => $seatMap->id], ['is_seated' => true, 'price_zone' => 'standard', 'quantity' => $seatCount]);

        return [$event, $seats];
    }

    /**
     * @param  array<int, int>  $tickets
     * @param  list<int>  $seats
     */
    protected function holdTickets(Event $event, array $tickets = [], array $seats = []): TestResponse
    {
        return $this->post(route('checkout.store', $event), array_filter(['tickets' => $tickets, 'seats' => $seats]));
    }

    protected function latestOrder(): Order
    {
        return Order::latest('id')->firstOrFail();
    }

    /**
     * @param  array<string, mixed>  $overrides
     */
    protected function fillDetails(Order $order, array $overrides = []): TestResponse
    {
        return $this->put(route('checkout.details', $order), [
            'name' => 'Rahim Uddin',
            'email' => 'rahim@example.com',
            'phone' => '01712345678',
            ...$overrides,
        ]);
    }

    /**
     * Hold, fill details and start paying with the sandbox gateway.
     */
    protected function startSandboxPayment(Event $event, int $quantity = 1, string $gateway = 'bkash'): Payment
    {
        $this->holdTickets($event, [$event->ticketTypes->first()->id => $quantity]);
        $order = $this->latestOrder();
        $this->fillDetails($order);
        $this->post(route('checkout.pay', $order), ['gateway' => $gateway]);

        return Payment::where('order_id', $order->id)->latest('id')->firstOrFail();
    }

    /**
     * Pay on the sandbox page and come back to the return URL.
     */
    protected function completeSandboxPayment(Payment $payment, string $outcome = 'pay'): TestResponse
    {
        $returnUrl = $this->post(route('payments.sandbox.complete', $payment->gateway_payment_id), ['outcome' => $outcome])->headers->get('Location');

        return $this->get($returnUrl);
    }

    protected function buyThroughSandbox(Event $event, int $quantity = 1): Order
    {
        $payment = $this->startSandboxPayment($event, $quantity);
        $this->completeSandboxPayment($payment);

        return $payment->order->fresh();
    }

    protected function lastSmsCode(): string
    {
        preg_match('/\b(\d{6})\b/', SmsLog::latest('id')->value('message'), $matches);

        return $matches[1];
    }
}
