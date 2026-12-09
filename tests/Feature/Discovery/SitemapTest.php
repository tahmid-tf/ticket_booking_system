<?php

namespace Tests\Feature\Discovery;

use App\Enums\EventStatus;
use App\Enums\EventVisibility;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class SitemapTest extends TestCase
{
    use CreatesListedEvents;
    use RefreshDatabase;

    public function test_sitemap_lists_public_events_and_their_organizers(): void
    {
        $listed = $this->listedEvent();
        $draft = $this->listedEvent(['status' => EventStatus::Draft]);
        $private = $this->listedEvent(['visibility' => EventVisibility::Private]);
        $unlisted = $this->listedEvent(['visibility' => EventVisibility::Unlisted]);

        $this->get(route('sitemap'))
            ->assertOk()
            ->assertHeader('Content-Type', 'application/xml; charset=UTF-8')
            ->assertSee('<loc>'.route('events.show', $listed).'</loc>', false)
            ->assertSee('<loc>'.route('organizers.show', $listed->organization).'</loc>', false)
            ->assertDontSee(route('events.show', $draft))
            ->assertDontSee(route('events.show', $private))
            ->assertDontSee(route('events.show', $unlisted))
            ->assertDontSee(route('organizers.show', $draft->organization));
    }

    public function test_robots_txt_points_to_the_sitemap(): void
    {
        $this->get('/robots.txt')
            ->assertOk()
            ->assertSee('Sitemap: '.route('sitemap'))
            ->assertSee('Disallow: /organizer');
    }
}
