<?php

namespace Tests\Feature\Models;

use App\Models\Event;
use Illuminate\Foundation\Testing\DatabaseTruncation;
use Tests\TestCase;

/**
 * Commit rows so InnoDB full-text searches can find them. Truncate the tables after each
 * test to keep committed data out of later tests.
 */
class EventSearchTest extends TestCase
{
    use DatabaseTruncation;

    protected function tearDown(): void
    {
        $this->truncateTablesForAllConnections();

        parent::tearDown();
    }

    public function test_search_scope_matches_title_and_description_words(): void
    {
        $byTitle = Event::factory()->create(['title' => 'Monsoon Jazz Evening', 'description' => 'Live music.']);
        $byDescription = Event::factory()->create(['title' => 'Riverside Night', 'description' => 'A night of smooth jazz by the river.']);
        Event::factory()->create(['title' => 'Comedy Hour', 'description' => 'Stand-up comedians.']);

        $ids = Event::search('jazz')->pluck('id')->sort()->values()->all();

        $this->assertSame([$byTitle->id, $byDescription->id], $ids);
    }
}
