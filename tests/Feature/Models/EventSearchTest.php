<?php

namespace Tests\Feature\Models;

use App\Models\Event;
use Illuminate\Foundation\Testing\DatabaseTruncation;
use Tests\TestCase;

/**
 * Uses truncation, not transactions: InnoDB full-text indexes do not see
 * rows inserted in an uncommitted transaction. Tables are also truncated
 * after the test so committed rows never leak into transactional tests.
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
