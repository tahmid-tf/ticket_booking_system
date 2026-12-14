<?php

namespace Tests\Feature\Organizer;

use App\Enums\EventStatus;
use App\Enums\KycStatus;
use App\Enums\OrganizationRole;
use App\Enums\TransferPolicy;
use App\Events\EventCancelled;
use App\Models\Category;
use App\Models\City;
use App\Models\Event;
use App\Models\Organization;
use App\Models\PayoutAccount;
use App\Models\Plan;
use App\Models\Subscription;
use App\Models\TicketType;
use App\Models\User;
use App\Models\Venue;
use App\Support\Events\EventEditorProps;
use App\Support\SeatMaps\SeatMapLayout;
use App\Support\SeatMaps\SeatMapWriter;
use Database\Seeders\BillingSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Event as EventFacade;
use Illuminate\Support\Facades\Storage;
use Illuminate\Testing\TestResponse;
use Inertia\Testing\AssertableInertia as Assert;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

/**
 * Seeded plans: Starter (no seat maps), Growth (seat maps), Pay per event.
 */
class EventWizardTest extends TestCase
{
    use RefreshDatabase;

    private const MAP_LOCATION = [
        'latitude' => 23.788153,
        'longitude' => 90.359537,
        'map_place' => 'Paikpara, Dhaka',
        'map_url' => 'https://maps.app.goo.gl/DQVAo1ebxJPsXdMi6',
    ];

    private User $owner;

    private Organization $organization;

    protected function setUp(): void
    {
        parent::setUp();

        $this->seed(BillingSeeder::class);
        $this->owner = User::factory()->create();
        $this->organization = $this->onboardedOrganization($this->owner, 'growth');
    }

    public function test_owner_creates_a_draft_on_the_current_plan(): void
    {
        $category = Category::factory()->create();

        $response = $this->actingAs($this->owner)->post(route('organizer.events.store'), ['title' => 'Jazz Night', 'category_id' => $category->id]);

        $event = Event::sole();
        $response->assertRedirect(route('organizer.events.edit', [$event, 'schedule']));
        $this->assertSame(EventStatus::Draft, $event->status);
        $this->assertSame('growth', $event->plan->slug);
        $this->assertTrue($event->organization->is($this->organization));
    }

    /**
     * @return array<string, array{string}>
     */
    public static function wizardSteps(): array
    {
        return array_combine(EventEditorProps::STEPS, array_map(fn (string $step) => [$step], EventEditorProps::STEPS));
    }

    #[DataProvider('wizardSteps')]
    public function test_each_wizard_step_renders(string $step): void
    {
        $event = $this->draft();
        TicketType::factory()->for($event)->create();

        $this->actingAs($this->owner)
            ->get(route('organizer.events.edit', [$event, $step]))
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('organizer/events/edit')
                ->where('step', $step)
                ->where('event.ulid', $event->ulid)
                ->has('checklist')
                ->missing('fees'));
    }

    public function test_events_list_shows_sales_against_capacity(): void
    {
        $event = Event::factory()->published()->for($this->organization)->create();
        TicketType::factory()->for($event)->create(['quantity' => 200, 'quantity_sold' => 25]);

        $this->actingAs($this->owner)
            ->get(route('organizer.events.index'))
            ->assertInertia(fn (Assert $page) => $page
                ->component('organizer/events/index')
                ->where('events.0.sold', 25)
                ->where('events.0.capacity', 200)
                ->where('events.0.can_delete', false));
    }

    public function test_finance_members_cannot_create_events(): void
    {
        $finance = User::factory()->create();
        $this->organization->members()->attach($finance, ['role' => OrganizationRole::Finance]);

        $this->actingAs($finance)
            ->post(route('organizer.events.store'), ['title' => 'Jazz Night', 'category_id' => Category::factory()->create()->id])
            ->assertForbidden();

        $this->assertSame(0, Event::count());
    }

    public function test_another_organizations_event_is_not_found(): void
    {
        $event = Event::factory()->create();

        $this->actingAs($this->owner)->get(route('organizer.events.edit', [$event, 'basics']))->assertNotFound();
        $this->actingAs($this->owner)->put(route('organizer.events.basics', $event), ['title' => 'Hijacked', 'category_id' => $event->category_id])->assertNotFound();
    }

    public function test_description_html_is_sanitized(): void
    {
        $event = $this->draft();

        $this->actingAs($this->owner)->put(route('organizer.events.basics', $event), [
            'title' => 'Jazz Night',
            'category_id' => $event->category_id,
            'description' => '<p onclick="steal()">Hello <strong>world</strong></p><script>alert(1)</script><a href="javascript:alert(1)">x</a><a href="https://example.com">site</a>',
        ])->assertSessionHasNoErrors();

        $description = $event->fresh()->description;
        $this->assertStringContainsString('<strong>world</strong>', $description);
        $this->assertStringNotContainsString('script', $description);
        $this->assertStringNotContainsString('onclick', $description);
        $this->assertStringNotContainsString('javascript:', $description);
        $this->assertStringContainsString('rel="noopener noreferrer nofollow"', $description);
    }

    public function test_schedule_times_are_stored_in_utc(): void
    {
        $event = $this->draft();
        $venue = Venue::factory()->create(['organization_id' => $this->organization->id]);

        $this->actingAs($this->owner)->put(route('organizer.events.schedule', $event), [
            'is_online' => false,
            'venue_id' => $venue->id,
            'starts_at' => '2027-03-10T19:00',
            'ends_at' => '2027-03-10T23:00',
        ])->assertSessionHasNoErrors();

        $event->refresh();
        $this->assertSame('2027-03-10 13:00:00', $event->starts_at->utc()->toDateTimeString());
        $this->assertSame($venue->id, $event->venue_id);
        $this->assertSame($venue->city_id, $event->city_id);
    }

    public function test_another_organizations_venue_is_rejected(): void
    {
        $event = $this->draft();
        $foreign = Venue::factory()->create(['organization_id' => Organization::factory()->create()->id]);

        $this->actingAs($this->owner)
            ->put(route('organizer.events.schedule', $event), ['is_online' => false, 'venue_id' => $foreign->id])
            ->assertSessionHasErrors('venue_id');
    }

    public function test_a_written_address_becomes_the_events_location(): void
    {
        $event = $this->draft();
        $city = City::factory()->create();

        $this->writeAddress($event, $city, 'Army Stadium', 'Airport Road, Banani')->assertSessionHasNoErrors();

        $venue = $event->fresh()->venue;
        $this->assertSame('Army Stadium', $venue->name);
        $this->assertSame('Airport Road, Banani', $venue->address);
        $this->assertTrue($venue->organization->is($this->organization));
        $this->assertSame($city->id, $event->fresh()->city_id);
    }

    public function test_correcting_a_written_address_updates_it_instead_of_adding_another(): void
    {
        $event = $this->draft();
        $city = City::factory()->create();

        $this->writeAddress($event, $city, 'Army', 'Airport Road');
        $this->writeAddress($event, $city, 'Army Stadium', 'Airport Road, Banani');

        $this->assertSame('Army Stadium', $this->organization->venues()->sole()->name);
    }

    public function test_changing_an_address_leaves_other_events_at_that_place_alone(): void
    {
        $venue = Venue::factory()->create(['organization_id' => $this->organization->id, 'name' => 'Army Stadium']);
        $other = $this->draft(['venue_id' => $venue->id]);
        $event = $this->draft(['venue_id' => $venue->id]);

        $this->writeAddress($event, $venue->city, 'New Hall', 'Gulshan 2');

        $this->assertSame('New Hall', $event->fresh()->venue->name);
        $this->assertSame('Army Stadium', $other->fresh()->venue->name);
    }

    public function test_an_address_never_overwrites_a_shared_venue(): void
    {
        $shared = Venue::factory()->create(['organization_id' => null, 'name' => 'Shared Hall']);
        $event = $this->draft(['venue_id' => $shared->id]);

        $this->writeAddress($event, $shared->city, 'My Hall', 'Gulshan 2');

        $this->assertSame('My Hall', $event->fresh()->venue->name);
        $this->assertSame('Shared Hall', $shared->fresh()->name);
    }

    public function test_a_half_written_address_keeps_the_saved_location(): void
    {
        $venue = Venue::factory()->create(['organization_id' => $this->organization->id]);
        $event = $this->draft(['venue_id' => $venue->id]);

        $this->writeAddress($event, $venue->city, 'New Hall', '')->assertSessionHasNoErrors();

        $this->assertSame($venue->id, $event->fresh()->venue_id);
        $this->assertSame($venue->name, $venue->fresh()->name);
    }

    public function test_a_map_location_is_saved_and_shown_again(): void
    {
        $event = $this->draft();

        $this->writeAddress($event, City::factory()->create(), 'Army Stadium', 'Airport Road', self::MAP_LOCATION)->assertSessionHasNoErrors();

        $this->get(route('organizer.events.edit', [$event, 'schedule']))
            ->assertInertia(fn (Assert $page) => $page
                ->where('event.venue_id', $event->fresh()->venue_id)
                ->where('venues.0.latitude', 23.788153)
                ->where('venues.0.longitude', 90.359537)
                ->where('venues.0.map_place', 'Paikpara, Dhaka')
                ->where('venues.0.map_url', 'https://maps.app.goo.gl/DQVAo1ebxJPsXdMi6'));
    }

    public function test_removing_the_map_location_clears_its_details_but_keeps_the_address(): void
    {
        $event = $this->draft();
        $city = City::factory()->create();
        $this->writeAddress($event, $city, 'Army Stadium', 'Airport Road', self::MAP_LOCATION);

        $this->writeAddress($event, $city, 'Army Stadium', 'Airport Road', ['latitude' => null, 'longitude' => null] + self::MAP_LOCATION)->assertSessionHasNoErrors();

        $venue = $event->fresh()->venue;
        $this->assertSame('Army Stadium', $venue->name);
        $this->assertNull($venue->latitude);
        $this->assertNull($venue->longitude);
        $this->assertNull($venue->map_place);
        $this->assertNull($venue->map_url);
    }

    public function test_an_event_is_published_without_a_map_location(): void
    {
        $event = $this->readyEvent();

        $this->writeAddress($event, City::factory()->create(), 'Army Stadium', 'Airport Road', [
            'latitude' => null,
            'longitude' => null,
            'map_place' => null,
            'map_url' => null,
            'starts_at' => now()->addWeek()->format('Y-m-d\TH:i'),
            'ends_at' => now()->addWeek()->addHours(3)->format('Y-m-d\TH:i'),
        ])->assertSessionHasNoErrors();
        $this->post(route('organizer.events.publish', $event))->assertSessionHasNoErrors();

        $this->assertNull($event->fresh()->venue->latitude);
        $this->assertNotSame(EventStatus::Draft, $event->fresh()->status);
    }

    /**
     * @return array<string, array{array<string, mixed>, string}>
     */
    public static function invalidMapLocations(): array
    {
        return [
            'latitude outside Bangladesh' => [['latitude' => 51.5], 'latitude'],
            'longitude outside Bangladesh' => [['longitude' => -0.12], 'longitude'],
            'latitude is not a number' => [['latitude' => 'north'], 'latitude'],
            'latitude without longitude' => [['longitude' => null], 'longitude'],
            'longitude without latitude' => [['latitude' => null], 'latitude'],
            'place name too long' => [['map_place' => str_repeat('a', 256)], 'map_place'],
            'link to another site' => [['map_url' => 'https://example.com/maps'], 'map_url'],
        ];
    }

    /**
     * @param  array<string, mixed>  $invalid
     */
    #[DataProvider('invalidMapLocations')]
    public function test_an_invalid_map_location_is_refused(array $invalid, string $field): void
    {
        $event = $this->draft();

        $this->writeAddress($event, City::factory()->create(), 'Army Stadium', 'Airport Road', $invalid + self::MAP_LOCATION)->assertSessionHasErrors($field);

        $this->assertNull($event->fresh()->venue_id);
        $this->assertSame(0, $this->organization->venues()->count());
    }

    public function test_multi_day_sessions_set_the_event_window(): void
    {
        $event = $this->draft();

        $this->actingAs($this->owner)->put(route('organizer.events.schedule', $event), [
            'is_online' => true,
            'sessions' => [
                ['name' => 'Day 2', 'starts_at' => '2027-03-11T10:00', 'ends_at' => '2027-03-11T18:00'],
                ['name' => 'Day 1', 'starts_at' => '2027-03-10T10:00', 'ends_at' => '2027-03-10T18:00'],
            ],
        ])->assertSessionHasNoErrors();

        $event->refresh();
        $this->assertSame(['Day 1', 'Day 2'], $event->sessions()->orderBy('starts_at')->pluck('name')->all());
        $this->assertSame('2027-03-10 04:00:00', $event->starts_at->utc()->toDateTimeString());
        $this->assertSame('2027-03-11 12:00:00', $event->ends_at->utc()->toDateTimeString());
    }

    public function test_ticket_types_are_created_updated_and_removed(): void
    {
        $event = $this->draft();
        $kept = TicketType::factory()->for($event)->create(['name' => 'General']);
        TicketType::factory()->for($event)->create(['name' => 'Old']);

        $this->actingAs($this->owner)->put(route('organizer.events.tickets', $event), $this->ticketsPayload([
            ['id' => $kept->id, 'name' => 'General admission', 'price' => 150000, 'quantity' => 300],
            ['name' => 'VIP', 'price' => 400000, 'quantity' => 50],
        ]))->assertSessionHasNoErrors();

        $types = $event->ticketTypes()->orderBy('sort_order')->get();
        $this->assertSame(['General admission', 'VIP'], $types->pluck('name')->all());
        $this->assertSame($kept->id, $types[0]->id);
        $this->assertSame(150000, $types[0]->price);
        $this->assertSoftDeleted('ticket_types', ['name' => 'Old']);
    }

    public function test_seat_types_without_seats_are_not_shown_to_buyers(): void
    {
        $event = Event::factory()->published()->for($this->organization)->create();

        $this->actingAs($this->owner)->put(route('organizer.events.tickets', $event), $this->ticketsPayload([
            ['name' => 'VIP', 'price' => 0, 'quantity' => 0],
            ['name' => 'Normal', 'price' => 50000, 'quantity' => 300],
        ]))->assertSessionHasNoErrors();

        $this->assertSame(2, $event->ticketTypes()->count());
        $this->get(route('events.show', $event))->assertInertia(fn (Assert $page) => $page
            ->has('event.ticket_types', 1)
            ->where('event.ticket_types.0.name', 'Normal'));
    }

    public function test_the_price_of_a_sold_ticket_type_is_locked(): void
    {
        $event = $this->draft();
        $sold = TicketType::factory()->for($event)->create(['price' => 100000, 'quantity' => 100, 'quantity_sold' => 3]);

        $this->actingAs($this->owner)
            ->put(route('organizer.events.tickets', $event), $this->ticketsPayload([['id' => $sold->id, 'name' => $sold->name, 'price' => 90000, 'quantity' => 100]]))
            ->assertSessionHasErrors('ticket_types.0.price');

        $this->assertSame(100000, $sold->fresh()->price);
    }

    public function test_a_promo_code_cannot_discount_more_than_everything(): void
    {
        $event = $this->draft();

        $this->actingAs($this->owner)->put(route('organizer.events.tickets', $event), $this->ticketsPayload(
            [['name' => 'General', 'price' => 100000, 'quantity' => 10]],
            [['code' => 'FREEBIE', 'discount_type' => 'percent', 'discount_value' => 15000]],
        ))->assertSessionHasErrors('promo_codes.0.discount_value');
    }

    public function test_seated_ticket_quantity_comes_from_the_seat_map_zone(): void
    {
        $venue = Venue::factory()->create(['organization_id' => $this->organization->id]);
        $seatMap = app(SeatMapWriter::class)->create($venue, 'Hall', $this->twoZoneLayout());
        $event = $this->draft(['venue_id' => $venue->id]);

        $this->actingAs($this->owner)->put(route('organizer.events.tickets', $event), ['seat_map_id' => $seatMap->id] + $this->ticketsPayload([
            ['name' => 'Front', 'price' => 200000, 'quantity' => 1, 'is_seated' => true, 'price_zone' => 'front'],
        ]))->assertSessionHasNoErrors();

        $this->assertSame(19, $event->ticketTypes()->sole()->quantity, 'Front zone: 20 seats with one blocked.');
        $this->assertSame($seatMap->id, $event->fresh()->seat_map_id);
    }

    public function test_seated_events_on_plans_without_seat_maps_pay_for_the_add_on(): void
    {
        $starterOwner = User::factory()->create();
        $organization = $this->onboardedOrganization($starterOwner, 'starter');
        $venue = Venue::factory()->create(['organization_id' => $organization->id]);
        $seatMap = app(SeatMapWriter::class)->create($venue, 'Hall', $this->twoZoneLayout());
        $event = Event::factory()->for($organization)->create(['venue_id' => $venue->id, 'plan_id' => $organization->currentPlan()->id]);

        $this->actingAs($starterOwner)->put(route('organizer.events.tickets', $event), ['seat_map_id' => $seatMap->id] + $this->ticketsPayload([
            ['name' => 'Front', 'price' => 200000, 'quantity' => 1, 'is_seated' => true, 'price_zone' => 'front'],
        ]))->assertSessionHasNoErrors();

        $this->assertSame(['seat-map'], $event->addons()->pluck('slug')->all());
    }

    public function test_fair_access_settings_are_saved_and_id_checks_turn_on_names(): void
    {
        $event = $this->draft();

        $this->actingAs($this->owner)->put(route('organizer.events.tickets', $event), [
            'max_per_buyer' => 4,
            'requires_id_check' => true,
            'requires_attendee_names' => false,
            'transfer_policy' => 'once',
            'rotating_qr' => true,
        ] + $this->ticketsPayload([['name' => 'General', 'price' => 50000, 'quantity' => 100]]))->assertSessionHasNoErrors();

        $event->refresh();
        $this->assertSame(4, $event->max_per_buyer);
        $this->assertTrue($event->requires_id_check);
        $this->assertTrue($event->requires_attendee_names);
        $this->assertSame(TransferPolicy::Once, $event->transfer_policy);
        $this->assertTrue($event->rotating_qr);
    }

    /**
     * @return array<string, array{string, list<string>}>
     */
    public static function waitingRoomPlans(): array
    {
        return [
            'starter pays for the add-on' => ['starter', ['waiting-room']],
            'pro has it included' => ['pro', []],
        ];
    }

    /**
     * @param  list<string>  $expectedAddons
     */
    #[DataProvider('waitingRoomPlans')]
    public function test_the_waiting_room_is_an_add_on_unless_the_plan_includes_it(string $plan, array $expectedAddons): void
    {
        $owner = User::factory()->create();
        $organization = $this->onboardedOrganization($owner, $plan);
        $event = Event::factory()->for($organization)->create(['plan_id' => $organization->currentPlan()->id]);

        $this->actingAs($owner)->put(route('organizer.events.tickets', $event), ['waiting_room' => true, 'waiting_room_rate' => 300] + $this->ticketsPayload([
            ['name' => 'General', 'price' => 50000, 'quantity' => 100],
        ]))->assertSessionHasNoErrors();

        $this->assertSame($expectedAddons, $event->addons()->pluck('slug')->all());
        $this->assertSame(300, $event->fresh()->waiting_room_rate);
    }

    public function test_an_incomplete_event_cannot_be_published(): void
    {
        $event = $this->draft();

        $this->actingAs($this->owner)->post(route('organizer.events.publish', $event))->assertSessionHasErrors('event');

        $this->assertSame(EventStatus::Draft, $event->fresh()->status);
    }

    public function test_verified_organizers_publish_immediately_with_frozen_fees(): void
    {
        Storage::fake('public');
        $this->organization->update(['kyc_status' => KycStatus::Verified]);
        $event = $this->readyEvent();

        $this->actingAs($this->owner)->post(route('organizer.events.publish', $event))->assertRedirect(route('organizer.events.index'));

        $event->refresh();
        $this->assertSame(EventStatus::Published, $event->status);
        $this->assertNotNull($event->published_at);
        $this->assertSame('growth', $event->fee_snapshot['plan']);
        $this->assertSame(1500, $event->fee_snapshot['vat_bps']);
    }

    public function test_unverified_organizers_go_to_review(): void
    {
        Storage::fake('public');
        $event = $this->readyEvent();

        $this->actingAs($this->owner)->post(route('organizer.events.publish', $event));

        $event->refresh();
        $this->assertSame(EventStatus::InReview, $event->status);
        $this->assertNull($event->fee_snapshot);
    }

    public function test_cancelling_a_live_event_records_the_reason_and_triggers_refunds(): void
    {
        EventFacade::fake([EventCancelled::class]);
        $event = Event::factory()->published()->for($this->organization)->create();

        $this->actingAs($this->owner)
            ->post(route('organizer.events.cancel', $event), ['reason' => 'The headliner fell ill.'])
            ->assertRedirect(route('organizer.events.index'));

        $event->refresh();
        $this->assertSame(EventStatus::Cancelled, $event->status);
        $this->assertSame('The headliner fell ill.', $event->cancellation_reason);
        EventFacade::assertDispatched(EventCancelled::class, fn (EventCancelled $cancelled) => $cancelled->event->is($event) && $cancelled->cancelledBy->is($this->owner));
    }

    public function test_a_draft_cannot_be_cancelled(): void
    {
        EventFacade::fake([EventCancelled::class]);
        $event = $this->draft();

        $this->actingAs($this->owner)->post(route('organizer.events.cancel', $event), ['reason' => 'Changed my mind entirely.'])->assertSessionHasErrors('event');

        EventFacade::assertNotDispatched(EventCancelled::class);
    }

    public function test_duplicating_copies_tickets_into_a_fresh_draft(): void
    {
        $event = Event::factory()->published()->for($this->organization)->create(['fee_snapshot' => ['plan' => 'growth']]);
        TicketType::factory()->for($event)->create(['name' => 'VIP', 'quantity_sold' => 40]);

        $this->actingAs($this->owner)->post(route('organizer.events.duplicate', $event));

        $copy = Event::latest('id')->first();
        $this->assertFalse($copy->is($event));
        $this->assertSame(EventStatus::Draft, $copy->status);
        $this->assertNull($copy->fee_snapshot);
        $this->assertNotSame($event->slug, $copy->slug);
        $this->assertSame(['VIP'], $copy->ticketTypes()->pluck('name')->all());
        $this->assertSame(0, $copy->ticketTypes()->sole()->quantity_sold);
    }

    public function test_drafts_can_be_deleted_but_published_events_cannot(): void
    {
        $draft = $this->draft();
        $published = Event::factory()->published()->for($this->organization)->create();

        $this->actingAs($this->owner)->delete(route('organizer.events.destroy', $draft))->assertRedirect(route('organizer.events.index'));
        $this->actingAs($this->owner)->delete(route('organizer.events.destroy', $published))->assertForbidden();

        $this->assertSoftDeleted($draft);
        $this->assertNotSoftDeleted($published);
    }

    public function test_cover_images_must_be_large_enough(): void
    {
        Storage::fake('public');
        $event = $this->draft();

        $this->actingAs($this->owner)
            ->post(route('organizer.events.cover', $event), ['cover' => UploadedFile::fake()->image('small.jpg', 400, 225)])
            ->assertSessionHasErrors('cover');

        $this->actingAs($this->owner)
            ->post(route('organizer.events.cover', $event), ['cover' => UploadedFile::fake()->image('cover.jpg', 1600, 900)])
            ->assertSessionHasNoErrors();

        $this->assertTrue($event->fresh()->hasMedia('cover'));
    }

    public function test_finished_events_are_marked_ended(): void
    {
        $finished = Event::factory()->published()->create(['starts_at' => now()->subHours(5), 'ends_at' => now()->subHour()]);
        $running = Event::factory()->published()->create(['starts_at' => now()->subHour(), 'ends_at' => now()->addHour()]);

        $this->artisan('events:mark-ended')->assertSuccessful();

        $this->assertSame(EventStatus::Ended, $finished->fresh()->status);
        $this->assertSame(EventStatus::Published, $running->fresh()->status);
    }

    /**
     * @param  array<string, mixed>  $extra
     */
    private function writeAddress(Event $event, City $city, string $name, string $address, array $extra = []): TestResponse
    {
        return $this->actingAs($this->owner)->put(route('organizer.events.schedule', $event), [
            'is_online' => false,
            'venue_id' => null,
            'venue_name' => $name,
            'address' => $address,
            'city_id' => $city->id,
        ] + $extra);
    }

    private function onboardedOrganization(User $owner, string $plan): Organization
    {
        $organization = Organization::factory()->withMember(OrganizationRole::Owner, $owner)->create(['kyc_submitted_at' => now()]);
        PayoutAccount::factory()->for($organization)->create();
        Subscription::factory()->for($organization)->for(Plan::firstWhere('slug', $plan))->create();

        return $organization;
    }

    /**
     * @param  array<string, mixed>  $attributes
     */
    private function draft(array $attributes = []): Event
    {
        return Event::factory()->for($this->organization)->create($attributes + ['plan_id' => Plan::firstWhere('slug', 'growth')->id]);
    }

    private function readyEvent(): Event
    {
        $event = $this->draft([
            'description' => '<p>A long enough description for the checklist.</p>',
            'is_online' => true,
            'starts_at' => now()->addWeek(),
            'ends_at' => now()->addWeek()->addHours(3),
        ]);
        TicketType::factory()->for($event)->create();
        $event->addMedia(UploadedFile::fake()->image('cover.jpg', 1600, 900))->toMediaCollection('cover');

        return $event;
    }

    /**
     * @param  list<array<string, mixed>>  $ticketTypes
     * @param  list<array<string, mixed>>  $promoCodes
     * @return array<string, mixed>
     */
    private function ticketsPayload(array $ticketTypes, array $promoCodes = []): array
    {
        return [
            'ticket_types' => array_map(fn (array $type) => $type + ['min_per_order' => 1, 'max_per_order' => 10], $ticketTypes),
            'promo_codes' => $promoCodes,
            'questions' => [],
        ];
    }

    private function twoZoneLayout(): SeatMapLayout
    {
        return SeatMapLayout::fromArray([
            'width' => 800,
            'height' => 600,
            'stage' => null,
            'zones' => [['key' => 'front', 'name' => 'Front', 'color' => '#7c3aed'], ['key' => 'back', 'name' => 'Back', 'color' => '#2563eb']],
            'sections' => [
                ['id' => 'a', 'name' => 'Front', 'zone' => 'front', 'x' => 100, 'y' => 100, 'rows' => 2, 'seats_per_row' => 10, 'first_row' => 'A', 'first_number' => 1, 'seat_spacing' => 30, 'row_spacing' => 30, 'seats' => ['A1' => 'blocked']],
                ['id' => 'b', 'name' => 'Back', 'zone' => 'back', 'x' => 100, 'y' => 200, 'rows' => 3, 'seats_per_row' => 10, 'first_row' => 'C', 'first_number' => 1, 'seat_spacing' => 30, 'row_spacing' => 30],
            ],
        ]);
    }
}
