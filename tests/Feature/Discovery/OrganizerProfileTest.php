<?php

namespace Tests\Feature\Discovery;

use App\Models\Event;
use App\Models\Organization;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\TestCase;

class OrganizerProfileTest extends TestCase
{
    use CreatesListedEvents;
    use RefreshDatabase;

    private Organization $organization;

    protected function setUp(): void
    {
        parent::setUp();

        $this->organization = Organization::factory()->onboarded()->verified()->create(['name' => 'Nightjar Live']);
    }

    public function test_profile_lists_upcoming_public_events_only(): void
    {
        $upcoming = $this->listedEvent(['organization_id' => $this->organization->id]);
        Event::factory()->for($this->organization)->create();
        Event::factory()->published()->past()->for($this->organization)->create();

        $this->get(route('organizers.show', $this->organization))
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('organizers/show')
                ->where('organizer.name', 'Nightjar Live')
                ->where('organizer.verified', true)
                ->where('organizer.past_events_count', 1)
                ->has('events', 1)
                ->where('events.0.slug', $upcoming->slug)
            )
            ->assertSee('"@type":"Organization"', false);
    }

    public function test_organizers_who_have_not_finished_onboarding_have_no_profile(): void
    {
        $this->get(route('organizers.show', Organization::factory()->create()))->assertNotFound();
    }

    public function test_guests_must_log_in_to_follow(): void
    {
        $this->post(route('organizers.follow', $this->organization))->assertRedirect(route('login'));

        $this->assertSame(0, $this->organization->followers()->count());
    }

    public function test_following_twice_keeps_one_follow(): void
    {
        $buyer = User::factory()->create();

        $this->actingAs($buyer)->post(route('organizers.follow', $this->organization))->assertRedirect();
        $this->actingAs($buyer)->post(route('organizers.follow', $this->organization))->assertRedirect();

        $this->assertSame(1, $this->organization->followers()->count());
        $this->get(route('organizers.show', $this->organization))
            ->assertInertia(fn (Assert $page) => $page->where('organizer.is_following', true)->where('organizer.followers_count', 1));
    }

    public function test_unfollow_removes_only_the_viewers_follow(): void
    {
        $buyer = User::factory()->create();
        $other = User::factory()->create();
        $this->organization->followers()->attach([$buyer->id, $other->id]);

        $this->actingAs($buyer)->delete(route('organizers.unfollow', $this->organization))->assertRedirect();

        $this->assertSame([$other->id], $this->organization->followers()->pluck('users.id')->all());
    }

    public function test_cannot_follow_an_organizer_without_a_profile(): void
    {
        $this->actingAs(User::factory()->create())
            ->post(route('organizers.follow', Organization::factory()->create()))
            ->assertNotFound();
    }
}
