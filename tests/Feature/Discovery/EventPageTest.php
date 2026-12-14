<?php

namespace Tests\Feature\Discovery;

use App\Enums\EventStatus;
use App\Enums\EventVisibility;
use App\Enums\OrganizationRole;
use App\Models\Event;
use App\Models\Organization;
use App\Models\TicketType;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Inertia\Testing\AssertableInertia as Assert;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

class EventPageTest extends TestCase
{
    use CreatesListedEvents;
    use RefreshDatabase;

    public function test_published_event_renders_for_guests(): void
    {
        $event = $this->listedEvent(['title' => 'Monsoon Jazz']);

        $this->get(route('events.show', $event))
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('events/show')
                ->where('event.title', 'Monsoon Jazz')
                ->where('event.is_on_sale', true)
                ->where('isPreview', false)
                ->has('event.ticket_types', 1)
            );
    }

    /**
     * @return array<string, array{array<string, mixed>}>
     */
    public static function hiddenFromGuests(): array
    {
        return [
            'draft' => [['status' => EventStatus::Draft, 'published_at' => null]],
            'in review' => [['status' => EventStatus::InReview, 'published_at' => null]],
            'private' => [['visibility' => EventVisibility::Private]],
        ];
    }

    /**
     * @param  array<string, mixed>  $state
     */
    #[DataProvider('hiddenFromGuests')]
    public function test_unpublished_and_private_events_are_not_found_for_outsiders(array $state): void
    {
        $event = $this->listedEvent($state);

        $this->get(route('events.show', $event))->assertNotFound();
        $this->actingAs(User::factory()->create())->get(route('events.show', $event))->assertNotFound();
    }

    public function test_organizer_team_can_preview_a_draft(): void
    {
        $member = User::factory()->create();
        $event = Event::factory()
            ->for(Organization::factory()->withMember(OrganizationRole::Scanner, $member))
            ->create(['status' => EventStatus::Draft]);

        $this->actingAs($member)
            ->get(route('events.show', $event))
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page->where('isPreview', true)->where('event.is_on_sale', false))
            ->assertSee('<meta name="robots" content="noindex,nofollow">', false);
    }

    public function test_unlisted_event_opens_by_link_but_is_not_indexed(): void
    {
        $event = $this->listedEvent(['visibility' => EventVisibility::Unlisted]);

        $this->get(route('events.show', $event))
            ->assertOk()
            ->assertSee('<meta name="robots" content="noindex,nofollow">', false);
    }

    public function test_cancelled_event_stays_visible_with_its_reason(): void
    {
        $event = $this->listedEvent(['status' => EventStatus::Cancelled, 'cancellation_reason' => 'Venue flooded']);

        $this->get(route('events.show', $event))
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page->where('event.cancellation_reason', 'Venue flooded')->where('event.is_on_sale', false))
            ->assertSee('"eventStatus":"https://schema.org/EventCancelled"', false);
    }

    public function test_page_has_social_tags_and_event_json_ld(): void
    {
        $event = $this->listedEvent(['title' => 'Monsoon Jazz', 'summary' => 'An evening of jazz.'], price: 100000);

        $this->get(route('events.show', $event))
            ->assertSee('<meta property="og:type" content="event">', false)
            ->assertSee('<meta property="og:title" content="Monsoon Jazz · '.config('brand.name').'">', false)
            ->assertSee('<meta property="og:description" content="An evening of jazz.">', false)
            ->assertSee('<link rel="canonical" href="'.route('events.show', $event).'">', false)
            ->assertSee('"@type":"Event"', false)
            ->assertSee('"priceCurrency":"BDT"', false);
    }

    public function test_json_ld_cannot_break_out_of_its_script_tag(): void
    {
        $event = $this->listedEvent(['title' => '</script><script>alert(1)</script>']);

        $this->get(route('events.show', $event))
            ->assertDontSee('</script><script>alert(1)', false);
    }

    public function test_published_prices_come_from_the_fee_snapshot(): void
    {
        $event = $this->listedEvent(['fee_snapshot' => [
            'plan' => 'starter', 'commission_bps' => 1000, 'per_ticket_fixed' => 0, 'per_ticket_cap' => null,
            'tiers' => [], 'vat_bps' => 0, 'gateway_rules' => [],
        ]], price: 100000);
        $event->plan->update(['commission_bps' => 0, 'per_ticket_fixed' => 0]);

        $this->get(route('events.show', $event))
            ->assertInertia(fn (Assert $page) => $page->where('event.ticket_types.0.buyer_price', 110000));
    }

    /**
     * @return array<string, array{array<string, bool>, int}>
     */
    public static function gatewayBases(): array
    {
        return [
            'published before the change: on the price plus our fee' => [[], 56400],
            'published since: on the ticket price' => [['gateway_on_ticket_price' => true], 56300],
        ];
    }

    /**
     * @param  array<string, bool>  $base
     */
    #[DataProvider('gatewayBases')]
    public function test_published_events_keep_the_gateway_formula_they_were_published_with(array $base, int $buyerPrice): void
    {
        $event = $this->listedEvent(['fee_snapshot' => $base + [
            'plan' => 'starter', 'commission_bps' => 0, 'per_ticket_fixed' => 5000, 'per_ticket_cap' => null,
            'tiers' => [], 'vat_bps' => 0, 'gateway_rules' => [['gateway' => 'bkash', 'method' => 'bkash', 'percent_bps' => 250, 'fixed' => 0]],
        ]], price: 50000);

        $this->get(route('events.show', $event))
            ->assertInertia(fn (Assert $page) => $page->where('event.ticket_types.0.buyer_price', $buyerPrice));
    }

    public function test_cover_is_served_as_responsive_webp_with_an_avif_hero(): void
    {
        Storage::fake('public');
        $event = $this->listedEvent();
        $event->addMedia(UploadedFile::fake()->image('cover.jpg', 1920, 1080))->toMediaCollection('cover');

        $this->get(route('events.show', $event))
            ->assertInertia(fn (Assert $page) => $page
                ->where('event.cover.card', fn (string $url) => str_ends_with($url, '-card.webp'))
                ->where('event.cover.card_2x', fn (string $url) => str_ends_with($url, '-card_2x.webp'))
                ->where('event.cover.hero', fn (string $url) => str_ends_with($url, '-hero.webp'))
                ->where('event.cover.hero_avif', fn (string $url) => str_ends_with($url, '-hero_avif.avif'))
            )
            ->assertSee('<meta property="og:image" content="'.$event->fresh()->getFirstMediaUrl('cover', 'card_2x').'">', false);

        [$width] = getimagesize(Storage::disk('public')->path($event->getFirstMedia('cover')->getPathRelativeToRoot('card')));
        $this->assertSame(480, $width);
    }

    public function test_hidden_ticket_types_are_not_shown(): void
    {
        $event = $this->listedEvent();
        TicketType::factory()->for($event)->create(['is_hidden' => true]);

        $this->get(route('events.show', $event))
            ->assertInertia(fn (Assert $page) => $page->has('event.ticket_types', 1));
    }

    public function test_related_events_share_category_or_city(): void
    {
        $event = $this->listedEvent();
        $sameCategory = $this->listedEvent(['category_id' => $event->category_id]);
        $this->listedEvent();

        $this->get(route('events.show', $event))
            ->assertInertia(fn (Assert $page) => $page->has('related', 1)->where('related.0.slug', $sameCategory->slug));
    }
}
