<?php

namespace Tests\Feature\Discovery;

use App\Enums\EventStatus;
use App\Enums\EventVisibility;
use App\Http\Controllers\HomeController;
use App\Models\City;
use App\Models\Event;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\TestCase;

class HomeFeedTest extends TestCase
{
    use CreatesListedEvents;
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        // Wednesday 9 December 2026, noon in Dhaka: the weekend is Fri 11 – Sat 12.
        $this->travelTo(CarbonImmutable::parse('2026-12-09 12:00', 'Asia/Dhaka'));
    }

    public function test_feed_lists_only_published_public_upcoming_events(): void
    {
        $listed = $this->listedEvent(['is_featured' => true]);
        $this->listedEvent(['is_featured' => true, 'status' => EventStatus::Draft]);
        $this->listedEvent(['is_featured' => true, 'visibility' => EventVisibility::Unlisted]);
        $this->listedEvent(['is_featured' => true, 'starts_at' => now()->subHour()]);

        $this->get(route('home'))
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('home')
                ->has('feed.featured', 1)
                ->where('feed.featured.0.slug', $listed->slug)
            );
    }

    public function test_this_weekend_covers_friday_and_saturday_in_dhaka(): void
    {
        $friday = $this->listedEvent(['starts_at' => CarbonImmutable::parse('2026-12-11 19:00', 'Asia/Dhaka')->utc()]);
        $saturdayLate = $this->listedEvent(['starts_at' => CarbonImmutable::parse('2026-12-12 23:30', 'Asia/Dhaka')->utc()]);
        $this->listedEvent(['starts_at' => CarbonImmutable::parse('2026-12-10 19:00', 'Asia/Dhaka')->utc()]);
        $this->listedEvent(['starts_at' => CarbonImmutable::parse('2026-12-13 10:00', 'Asia/Dhaka')->utc()]);

        $this->get(route('home'))
            ->assertInertia(fn (Assert $page) => $page
                ->where('feed.this_weekend', fn ($cards) => collect($cards)->pluck('slug')->all() === [$friday->slug, $saturdayLate->slug])
            );
    }

    public function test_chosen_city_fills_near_you_and_is_remembered(): void
    {
        $dhaka = City::factory()->create(['slug' => 'dhaka']);
        $inDhaka = $this->listedEvent(['city_id' => $dhaka->id]);
        $this->listedEvent();

        $this->get(route('home', ['city' => 'dhaka']))
            ->assertCookie(HomeController::CITY_COOKIE, 'dhaka')
            ->assertInertia(fn (Assert $page) => $page
                ->where('city.slug', 'dhaka')
                ->has('feed.near_you', 1)
                ->where('feed.near_you.0.slug', $inDhaka->slug)
            );

        $this->withCookie(HomeController::CITY_COOKIE, 'dhaka')
            ->get(route('home'))
            ->assertInertia(fn (Assert $page) => $page->where('city.slug', 'dhaka')->has('feed.near_you', 1));
    }

    public function test_without_a_city_near_you_is_empty(): void
    {
        $this->listedEvent();

        $this->get(route('home'))
            ->assertInertia(fn (Assert $page) => $page->where('city', null)->has('feed.near_you', 0));
    }

    public function test_trending_ranks_by_tickets_sold_in_the_last_week(): void
    {
        $steady = $this->listedEvent();
        $hot = $this->listedEvent();
        $old = $this->listedEvent();
        $this->sellTickets($steady, 2, now()->subDays(2));
        $this->sellTickets($hot, 5, now()->subDay());
        $this->sellTickets($old, 9, now()->subDays(20));

        $this->get(route('home'))
            ->assertInertia(fn (Assert $page) => $page
                ->where('feed.trending', fn ($cards) => array_slice(collect($cards)->pluck('slug')->all(), 0, 2) === [$hot->slug, $steady->slug])
            );
    }

    public function test_cached_feed_refreshes_when_an_event_changes(): void
    {
        $event = $this->listedEvent(['is_featured' => true, 'title' => 'Old Title']);
        $this->get(route('home'))->assertInertia(fn (Assert $page) => $page->where('feed.featured.0.title', 'Old Title'));

        $event->update(['title' => 'New Title']);

        $this->get(route('home'))->assertInertia(fn (Assert $page) => $page->where('feed.featured.0.title', 'New Title'));
    }

    public function test_category_tiles_count_upcoming_events(): void
    {
        $event = $this->listedEvent();
        Event::factory()->published()->past()->create(['category_id' => $event->category_id]);

        $this->get(route('home'))
            ->assertInertia(fn (Assert $page) => $page
                ->where('feed.categories', fn ($categories) => collect($categories)->firstWhere('slug', $event->category->slug)['count'] === 1)
            );
    }
}
