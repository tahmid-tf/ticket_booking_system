<?php

namespace Tests\Feature\Discovery;

use App\Models\Category;
use App\Models\City;
use App\Support\Discovery\EventCatalog;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Inertia\Testing\AssertableInertia as Assert;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

class BrowseEventsTest extends TestCase
{
    use CreatesListedEvents;
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        $this->travelTo(CarbonImmutable::parse('2026-12-09 12:00', 'Asia/Dhaka'));
    }

    /**
     * @param  array<string, string>  $query
     * @return list<string>
     */
    private function resultSlugs(array $query): array
    {
        return collect($this->results($query)['data'])->pluck('slug')->all();
    }

    /**
     * @param  array<string, string>  $query
     * @return array{data: list<array<string, mixed>>, meta: array{next_cursor: string|null}}
     */
    private function results(array $query = []): array
    {
        $response = $this->get(route('events.index', $query))
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page->component('events/index'));

        return $response->viewData('page')['props']['events'];
    }

    public function test_filters_by_city_and_category_slug(): void
    {
        $dhaka = City::factory()->create(['slug' => 'dhaka']);
        $comedy = Category::factory()->create(['slug' => 'comedy']);
        $match = $this->listedEvent(['city_id' => $dhaka->id, 'category_id' => $comedy->id]);
        $this->listedEvent(['city_id' => $dhaka->id]);
        $this->listedEvent(['category_id' => $comedy->id]);

        $this->assertSame([$match->slug], $this->resultSlugs(['city' => 'dhaka', 'category' => 'comedy']));
    }

    public function test_free_and_price_ceiling_filters_use_ticket_prices(): void
    {
        $free = $this->listedEvent(price: 0);
        $cheap = $this->listedEvent(['starts_at' => now()->addDays(2)], price: 40000);
        $this->listedEvent(price: 200000);

        $this->assertSame([$free->slug], $this->resultSlugs(['price' => 'free']));
        $this->assertEqualsCanonicalizing([$free->slug, $cheap->slug], $this->resultSlugs(['price' => '500']));
    }

    public function test_online_filter(): void
    {
        $online = $this->listedEvent(['is_online' => true]);
        $this->listedEvent();

        $this->assertSame([$online->slug], $this->resultSlugs(['online' => '1']));
    }

    /**
     * @return array<string, array{string, list<string>}>
     */
    public static function datePresets(): array
    {
        return [
            'today' => ['today', ['tonight']],
            'weekend' => ['weekend', ['saturday']],
            'week' => ['week', ['tonight', 'saturday', 'next-tuesday']],
        ];
    }

    /**
     * @param  list<string>  $expected
     */
    #[DataProvider('datePresets')]
    public function test_date_presets_use_dhaka_days(string $when, array $expected): void
    {
        $this->listedEvent(['slug' => 'tonight', 'starts_at' => CarbonImmutable::parse('2026-12-09 21:00', 'Asia/Dhaka')->utc()]);
        $this->listedEvent(['slug' => 'saturday', 'starts_at' => CarbonImmutable::parse('2026-12-12 19:00', 'Asia/Dhaka')->utc()]);
        $this->listedEvent(['slug' => 'next-tuesday', 'starts_at' => CarbonImmutable::parse('2026-12-15 19:00', 'Asia/Dhaka')->utc()]);
        $this->listedEvent(['slug' => 'next-month', 'starts_at' => CarbonImmutable::parse('2027-01-20 19:00', 'Asia/Dhaka')->utc()]);

        $this->assertSame($expected, $this->resultSlugs(['when' => $when]));
    }

    public function test_custom_date_range_includes_both_end_days(): void
    {
        $this->listedEvent(['slug' => 'first-day', 'starts_at' => CarbonImmutable::parse('2026-12-14 00:30', 'Asia/Dhaka')->utc()]);
        $this->listedEvent(['slug' => 'last-day', 'starts_at' => CarbonImmutable::parse('2026-12-15 23:30', 'Asia/Dhaka')->utc()]);
        $this->listedEvent(['slug' => 'after', 'starts_at' => CarbonImmutable::parse('2026-12-16 00:30', 'Asia/Dhaka')->utc()]);

        $this->assertSame(['first-day', 'last-day'], $this->resultSlugs(['from' => '2026-12-14', 'to' => '2026-12-15']));
    }

    public function test_results_are_cursor_paginated_in_start_order(): void
    {
        foreach (range(1, EventCatalog::PER_PAGE + 2) as $day) {
            $this->listedEvent(['slug' => "day-{$day}", 'starts_at' => now()->addDays($day)]);
        }

        $firstPage = $this->results();

        $this->assertCount(EventCatalog::PER_PAGE, $firstPage['data']);
        $this->assertSame('day-1', $firstPage['data'][0]['slug']);
        $this->assertNotNull($nextCursor = $firstPage['meta']['next_cursor']);
        $this->assertSame(['day-13', 'day-14'], $this->resultSlugs(['cursor' => $nextCursor]));
    }

    public function test_invalid_filters_are_rejected(): void
    {
        $this->get(route('events.index', ['when' => 'someday', 'price' => '99', 'to' => '2026-12-01', 'from' => '2026-12-05']))
            ->assertSessionHasErrors(['when', 'price', 'to']);
    }

    public function test_cards_show_the_all_in_price(): void
    {
        $this->listedEvent(price: 100000);

        $this->assertGreaterThan(100000, $this->results()['data'][0]['min_price']);
    }
}
