<?php

namespace Tests\Feature\Checkout;

use App\Models\Event;
use App\Models\User;
use App\Models\WaitingRoomEntry;
use App\Support\Access\Turnstile;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\Request as HttpRequest;
use Illuminate\Support\Facades\Http;
use Random\Engine\Mt19937;
use Random\Randomizer;
use Tests\TestCase;

class FairAccessTest extends TestCase
{
    use BuildsCheckouts, RefreshDatabase;

    private const SEED = 42;

    public function test_early_arrivals_get_random_places_and_latecomers_queue_behind(): void
    {
        $this->app->instance(Randomizer::class, new Randomizer(new Mt19937(self::SEED)));
        $event = $this->queuedEvent();
        $early = WaitingRoomEntry::factory()->count(5)->for($event)->create(['joined_at' => now()]);

        $this->travelTo($event->sales_start_at->copy()->addSecond());
        $this->post(route('events.queue.join', $event))->assertRedirect(route('events.queue', $event));
        $this->getJson(route('events.queue.status', $event))->assertOk();

        $expected = (new Randomizer(new Mt19937(self::SEED)))->shuffleArray($early->pluck('id')->all());
        $this->assertSame($expected, WaitingRoomEntry::whereIn('id', $early->pluck('id'))->orderBy('position')->pluck('id')->all());
        $this->assertSame(6, WaitingRoomEntry::latest('id')->first()->position, 'Someone who joins after opening goes to the back.');
    }

    public function test_places_are_let_in_at_the_events_rate_per_minute(): void
    {
        $event = $this->queuedEvent(['waiting_room_rate' => 2]);
        WaitingRoomEntry::factory()->count(2)->for($event)->create(['joined_at' => now()->subMinute()]);

        $this->travelTo($event->sales_start_at->copy()->addSeconds(5));
        $this->post(route('events.queue.join', $event));
        $this->getJson(route('events.queue.status', $event))->assertJson(['state' => 'queued', 'position' => 3, 'ahead' => 0, 'wait_minutes' => 1]);

        $this->travelTo($event->sales_start_at->copy()->addSeconds(65));
        $this->getJson(route('events.queue.status', $event))->assertJson(['state' => 'admitted']);
    }

    public function test_holding_tickets_needs_a_turn_from_the_queue(): void
    {
        $event = $this->queuedEvent();
        $ticketType = $event->ticketTypes->first();
        $this->travelTo($event->sales_start_at->copy()->addSecond());

        $this->holdTickets($event, [$ticketType->id => 1])->assertRedirect(route('events.queue', $event));
        $this->assertSame(0, $ticketType->fresh()->quantity_held);

        $this->post(route('events.queue.join', $event));
        $this->getJson(route('events.queue.status', $event))->assertJson(['state' => 'admitted']);

        $this->holdTickets($event, [$ticketType->id => 1])->assertRedirect(route('checkout.show', $this->latestOrder()));
        $this->assertSame(1, $ticketType->fresh()->quantity_held);
    }

    public function test_an_unused_turn_runs_out_and_rejoining_goes_to_the_back(): void
    {
        $event = $this->queuedEvent();
        $this->travelTo($event->sales_start_at->copy()->addSecond());
        $this->post(route('events.queue.join', $event));
        $this->getJson(route('events.queue.status', $event))->assertJson(['state' => 'admitted']);
        WaitingRoomEntry::factory()->for($event)->create(['joined_at' => now(), 'position' => 2]);

        $this->travel(16)->minutes();

        $this->getJson(route('events.queue.status', $event))->assertJson(['state' => 'expired']);
        $this->holdTickets($event, [$event->ticketTypes->first()->id => 1])->assertRedirect(route('events.queue', $event));

        $this->post(route('events.queue.join', $event));
        $this->getJson(route('events.queue.status', $event))->assertJson(['position' => 3]);
    }

    public function test_events_without_a_waiting_room_sell_straight_away(): void
    {
        $event = $this->onSaleEvent();

        $this->holdTickets($event, [$event->ticketTypes->first()->id => 1])->assertRedirect(route('checkout.show', $this->latestOrder()));
        $this->get(route('events.queue', $event))->assertRedirect(route('events.show', $event));
    }

    public function test_a_signed_in_buyer_cannot_go_over_the_limit_across_orders(): void
    {
        $event = $this->onSaleEvent(['max_per_buyer' => 3]);
        $this->actingAs(User::factory()->create());
        $this->buyThroughSandbox($event, 2);

        $this->holdTickets($event, [$event->ticketTypes->first()->id => 2])
            ->assertSessionHas('error', 'You can buy up to 3 tickets for this event. You already have 2.');

        $this->holdTickets($event, [$event->ticketTypes->first()->id => 1])->assertRedirect(route('checkout.show', $this->latestOrder()));
    }

    public function test_a_guest_cannot_go_over_the_limit_with_the_same_phone_in_a_new_session(): void
    {
        $event = $this->onSaleEvent(['max_per_buyer' => 2]);
        $this->buyThroughSandbox($event, 2);
        $this->flushSession();

        $this->holdTickets($event, [$event->ticketTypes->first()->id => 1]);
        $order = $this->latestOrder();

        $this->fillDetails($order, ['email' => 'someone-else@example.com'])->assertSessionHasErrors(['phone' => 'You can buy up to 2 tickets for this event. You already have 2.']);
        $this->assertNull($order->fresh()->buyer_phone);
    }

    public function test_payment_needs_a_passing_bot_check_when_turnstile_is_on(): void
    {
        config(['services.turnstile.site_key' => 'site-key', 'services.turnstile.secret' => 'secret-key']);
        Http::fake(['challenges.cloudflare.com/*' => Http::sequence()->push(['success' => false])->push(['success' => true])]);
        $event = $this->onSaleEvent();
        $this->holdTickets($event, [$event->ticketTypes->first()->id => 1]);
        $order = $this->latestOrder();
        $this->fillDetails($order);

        $this->post(route('checkout.pay', $order), ['gateway' => 'bkash', Turnstile::FIELD => 'bad-token'])->assertSessionHasErrors(Turnstile::FIELD);
        $this->assertSame(0, $order->payments()->count());

        $this->post(route('checkout.pay', $order), ['gateway' => 'bkash', Turnstile::FIELD => 'good-token'])->assertSessionHasNoErrors();
        $this->assertSame(1, $order->payments()->count());
        Http::assertSent(fn (HttpRequest $request) => $request['secret'] === 'secret-key' && $request['response'] === 'good-token');
    }

    public function test_turnstile_is_skipped_when_no_keys_are_configured(): void
    {
        Http::fake();
        $event = $this->onSaleEvent();

        $this->buyThroughSandbox($event);

        Http::assertNothingSent();
    }

    public function test_id_checks_require_a_name_for_every_ticket(): void
    {
        $event = $this->onSaleEvent(['requires_id_check' => true]);
        $this->holdTickets($event, [$event->ticketTypes->first()->id => 2]);

        $this->fillDetails($this->latestOrder(), ['attendees' => ['Rahim Uddin', '']])->assertSessionHasErrors('attendees.1');
    }

    /**
     * A waiting-room event whose sales open in ten minutes, so the queue is open.
     *
     * @param  array<string, mixed>  $attributes
     */
    private function queuedEvent(array $attributes = []): Event
    {
        return $this->onSaleEvent(['waiting_room' => true, 'sales_start_at' => now()->addMinutes(10), ...$attributes]);
    }
}
