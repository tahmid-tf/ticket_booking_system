<?php

namespace Tests\Feature\Models;

use App\Enums\EventStatus;
use App\Enums\EventVisibility;
use App\Models\City;
use App\Models\Event;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class EventTest extends TestCase
{
    use RefreshDatabase;

    public function test_published_scope_returns_only_public_published_events(): void
    {
        $listed = Event::factory()->published()->create();
        Event::factory()->create(['status' => EventStatus::Draft]);
        Event::factory()->published()->create(['visibility' => EventVisibility::Unlisted]);

        $ids = Event::published()->pluck('id')->all();

        $this->assertSame([$listed->id], $ids);
    }

    public function test_upcoming_scope_excludes_past_events_and_orders_by_start(): void
    {
        $later = Event::factory()->create(['starts_at' => now()->addDays(20)]);
        $sooner = Event::factory()->create(['starts_at' => now()->addDays(2)]);
        Event::factory()->past()->create();

        $ids = Event::upcoming()->pluck('id')->all();

        $this->assertSame([$sooner->id, $later->id], $ids);
    }

    public function test_in_city_scope_filters_by_city_model_or_id(): void
    {
        $dhaka = City::factory()->create();
        $inDhaka = Event::factory()->for($dhaka)->create();
        Event::factory()->create();

        $this->assertSame([$inDhaka->id], Event::inCity($dhaka)->pluck('id')->all());
        $this->assertSame([$inDhaka->id], Event::inCity($dhaka->id)->pluck('id')->all());
    }

    public function test_creating_an_event_generates_a_hidden_ticket_secret_and_ulid(): void
    {
        $event = Event::factory()->create();

        $this->assertSame(64, strlen($event->ticket_secret));
        $this->assertSame(26, strlen($event->ulid));
        $this->assertArrayNotHasKey('ticket_secret', $event->toArray());
    }

    public function test_is_on_sale_respects_status_start_and_sales_window(): void
    {
        $this->travelTo('2026-12-01 12:00:00');

        $onSale = Event::factory()->published()->make(['starts_at' => '2026-12-20 19:00:00']);
        $draft = Event::factory()->make(['starts_at' => '2026-12-20 19:00:00']);
        $notYet = Event::factory()->published()->make(['starts_at' => '2026-12-20 19:00:00', 'sales_start_at' => '2026-12-05 00:00:00']);
        $closed = Event::factory()->published()->make(['starts_at' => '2026-12-20 19:00:00', 'sales_end_at' => '2026-11-30 00:00:00']);
        $started = Event::factory()->published()->make(['starts_at' => '2026-12-01 10:00:00']);

        $this->assertTrue($onSale->isOnSale());
        $this->assertFalse($draft->isOnSale());
        $this->assertFalse($notYet->isOnSale());
        $this->assertFalse($closed->isOnSale());
        $this->assertFalse($started->isOnSale());
    }
}
