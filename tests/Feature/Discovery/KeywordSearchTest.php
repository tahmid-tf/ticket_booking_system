<?php

namespace Tests\Feature\Discovery;

use App\Models\Organization;
use Illuminate\Foundation\Testing\DatabaseTruncation;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\TestCase;

/**
 * Commit test data so MySQL full-text searches can find it. Truncate the tables between
 * tests to remove those committed rows.
 */
class KeywordSearchTest extends TestCase
{
    use CreatesListedEvents;
    use DatabaseTruncation;

    protected function tearDown(): void
    {
        $this->truncateTablesForAllConnections();

        parent::tearDown();
    }

    public function test_keywords_match_title_description_organizer_and_prefixes(): void
    {
        $byTitle = $this->listedEvent(['title' => 'Monsoon Jazz Evening', 'description' => 'Live music.']);
        $byDescription = $this->listedEvent(['title' => 'Riverside Night', 'description' => 'Smooth jazzy tunes by the river.']);
        $byOrganizer = $this->listedEvent(['title' => 'Winter Gala', 'description' => 'Dinner.', 'organization_id' => Organization::factory()->create(['name' => 'Jazz Collective'])->id]);
        $this->listedEvent(['title' => 'Comedy Hour', 'description' => 'Stand-up comedians.']);

        $this->get(route('events.index', ['q' => 'jazz']))
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page->where('events.data', fn ($cards) => collect($cards)->pluck('slug')->sort()->values()->all() === collect([$byTitle->slug, $byDescription->slug, $byOrganizer->slug])->sort()->values()->all()));
    }

    public function test_operator_characters_in_the_query_are_harmless(): void
    {
        $this->listedEvent(['title' => 'Monsoon Jazz Evening']);

        $this->get(route('events.index', ['q' => '+jazz* -"(evening)" @~<>']))
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page->has('events.data', 1));
    }
}
