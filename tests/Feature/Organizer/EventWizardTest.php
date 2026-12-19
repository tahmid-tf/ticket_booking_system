<?php

namespace Tests\Feature\Organizer;

use App\Enums\EventStatus;
use App\Enums\FeeMode;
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
                ->where('events.0.status', 'published')
                ->whereType('events.0.min_price', 'integer')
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

    public function test_an_event_can_run_over_several_days_with_one_start_and_end(): void
    {
        $event = $this->draft();
        $event->sessions()->create(['name' => 'Day 1', 'starts_at' => $event->starts_at]);

        $this->actingAs($this->owner)->put(route('organizer.events.schedule', $event), [
            'is_online' => true,
            'starts_at' => '2027-03-10T10:00',
            'ends_at' => '2027-03-11T18:00',
        ])->assertSessionHasNoErrors();

        $event->refresh();
        $this->assertSame('2027-03-10 04:00:00', $event->starts_at->utc()->toDateTimeString());
        $this->assertSame('2027-03-11 12:00:00', $event->ends_at->utc()->toDateTimeString());
        $this->assertSame(0, $event->sessions()->count(), 'Old session days no longer match the dates');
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

    public function test_the_wizard_shows_how_the_buyer_price_is_made_up(): void
    {
        $event = $this->draft(['fee_mode' => FeeMode::PassOn]);
        TicketType::factory()->for($event)->create(['price' => 50000, 'quantity' => 100]);

        $this->actingAs($this->owner)->get(route('organizer.events.edit', [$event, 'tickets']))
            ->assertInertia(fn (Assert $page) => $page
                ->where('event.ticket_types.0.buyer_price', 56300)
                ->where('event.ticket_types.0.fees', ['gateway' => 1250, 'gateway_bps' => 250, 'service' => 5000, 'rounding' => 50]));
    }

    public function test_saving_seats_keeps_sale_dates_and_hiding_set_before_they_left_the_form(): void
    {
        $event = $this->draft();
        $type = TicketType::factory()->for($event)->create(['name' => 'Early bird', 'is_hidden' => true, 'sales_end_at' => '2027-01-05 12:00:00']);

        $this->actingAs($this->owner)->put(route('organizer.events.tickets', $event), $this->ticketsPayload([
            ['id' => $type->id, 'name' => 'Early bird', 'price' => 150000, 'quantity' => 300],
            ['name' => 'VIP', 'price' => 400000, 'quantity' => 50],
        ]))->assertSessionHasNoErrors();

        $type->refresh();
        $this->assertSame(300, $type->quantity);
        $this->assertTrue($type->is_hidden);
        $this->assertSame('2027-01-05 12:00:00', $type->sales_end_at->toDateTimeString());

        $new = $event->ticketTypes()->firstWhere('name', 'VIP');
        $this->assertFalse($new->is_hidden);
        $this->assertNull($new->sales_start_at);
        $this->assertNull($new->sales_end_at);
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

    public function test_promo_codes_are_added_changed_and_removed(): void
    {
        $event = $this->draft();
        $kept = $event->promoCodes()->create(['code' => 'EARLY10', 'discount_type' => 'percent', 'discount_value' => 1000, 'uses' => 3, 'is_active' => false, 'ends_at' => '2027-01-05 12:00:00']);
        $event->promoCodes()->create(['code' => 'VIP', 'discount_type' => 'percent', 'discount_value' => 500]);

        $this->savePromoCodes($event, [
            ['id' => $kept->id, 'code' => 'EARLY10', 'discount_type' => 'percent', 'discount_value' => 2000, 'max_uses' => 50],
            ['id' => null, 'code' => 'vip', 'discount_type' => 'fixed', 'discount_value' => 10000],
        ])->assertSessionHasNoErrors();

        $kept->refresh();
        $this->assertSame([2000, 50, 3], [$kept->discount_value, $kept->max_uses, $kept->uses]);
        $this->assertFalse($kept->is_active, 'A paused code stays paused.');
        $this->assertSame('2027-01-05 12:00:00', $kept->ends_at->toDateTimeString());
        $this->assertSame(['EARLY10' => 2000, 'VIP' => 10000], $event->promoCodes()->orderBy('id')->pluck('discount_value', 'code')->all());
    }

    public function test_a_promo_code_row_without_a_code_does_not_block_saving(): void
    {
        $event = $this->draft();

        $this->savePromoCodes($event, [['id' => null, 'code' => '', 'discount_type' => 'percent', 'discount_value' => 1000]])->assertSessionHasNoErrors();

        $this->assertSame(1, $event->ticketTypes()->count());
        $this->assertSame(0, $event->promoCodes()->count());
    }

    /**
     * @return array<string, array{array<string, mixed>, string}>
     */
    public static function invalidPromoCodes(): array
    {
        return [
            'more than 100% off' => [['discount_value' => 15000], 'promo_codes.0.discount_value'],
            'no discount' => [['discount_value' => 0], 'promo_codes.0.discount_value'],
            'saved code emptied' => [['code' => ''], 'promo_codes.0.code'],
        ];
    }

    /**
     * @param  array<string, mixed>  $invalid
     */
    #[DataProvider('invalidPromoCodes')]
    public function test_an_invalid_promo_code_is_refused(array $invalid, string $field): void
    {
        $event = $this->draft();
        $code = $event->promoCodes()->create(['code' => 'EARLY10', 'discount_type' => 'percent', 'discount_value' => 1000]);

        $this->savePromoCodes($event, [$invalid + ['id' => $code->id, 'code' => 'EARLY10', 'discount_type' => 'percent', 'discount_value' => 1000]])->assertSessionHasErrors($field);

        $this->assertSame(1000, $code->fresh()->discount_value);
    }

    public function test_another_events_promo_code_cannot_be_changed(): void
    {
        $other = Event::factory()->create()->promoCodes()->create(['code' => 'THEIRS', 'discount_type' => 'percent', 'discount_value' => 1000]);

        $this->savePromoCodes($this->draft(), [['id' => $other->id, 'code' => 'MINE', 'discount_type' => 'percent', 'discount_value' => 9000]]);

        $this->assertSame(['THEIRS', 1000], [$other->fresh()->code, $other->fresh()->discount_value]);
    }

    public function test_seated_ticket_quantity_comes_from_the_seat_map_zone(): void
    {
        $venue = Venue::factory()->create(['organization_id' => $this->organization->id]);
        $seatMap = app(SeatMapWriter::class)->create($venue, 'Hall', $this->twoZoneLayout());
        $event = $this->draft(['venue_id' => $venue->id, 'seat_map_id' => $seatMap->id]);

        $this->actingAs($this->owner)->put(route('organizer.events.tickets', $event), $this->ticketsPayload([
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
        $event = Event::factory()->for($organization)->create(['venue_id' => $venue->id, 'seat_map_id' => $seatMap->id, 'plan_id' => $organization->currentPlan()->id]);

        $this->actingAs($starterOwner)->put(route('organizer.events.tickets', $event), $this->ticketsPayload([
            ['name' => 'Front', 'price' => 200000, 'quantity' => 1, 'is_seated' => true, 'price_zone' => 'front'],
        ]))->assertSessionHasNoErrors();

        $this->assertSame(['seat-map'], $event->addons()->pluck('slug')->all());
    }

    public function test_saving_seats_never_changes_settings_the_form_does_not_show(): void
    {
        $settings = ['max_per_buyer' => 4, 'requires_id_check' => true, 'requires_attendee_names' => true, 'requires_phone_otp' => true, 'sales_end_at' => '2027-01-05 12:00:00'];
        $event = $this->draft($settings + ['transfer_policy' => TransferPolicy::Once]);
        $event->promoCodes()->create(['code' => 'EARLY10', 'discount_type' => 'percent', 'discount_value' => 1000]);
        $event->questions()->create(['label' => 'T-shirt size', 'type' => 'text']);

        $this->actingAs($this->owner)
            ->put(route('organizer.events.tickets', $event), ['rotating_qr' => true] + $this->ticketsPayload([['name' => 'General', 'price' => 50000, 'quantity' => 100]]))
            ->assertSessionHasNoErrors();

        $event->refresh();
        $this->assertSame(['General'], $event->ticketTypes()->pluck('name')->all());
        $this->assertSame($settings, [...$event->only(array_keys($settings)), 'sales_end_at' => $event->sales_end_at->toDateTimeString()]);
        $this->assertSame(TransferPolicy::Once, $event->transfer_policy);
        $this->assertFalse($event->rotating_qr, 'Organizers cannot turn live QR codes on: tickets must be printable.');
        $this->assertSame(['EARLY10'], $event->promoCodes()->pluck('code')->all());
        $this->assertSame(['T-shirt size'], $event->questions()->pluck('label')->all());
    }

    public function test_moving_a_seated_draft_to_another_venue_turns_its_seats_into_general_admission(): void
    {
        $venue = Venue::factory()->create(['organization_id' => $this->organization->id]);
        $seatMap = app(SeatMapWriter::class)->create($venue, 'Hall', $this->twoZoneLayout());
        $event = $this->draft(['venue_id' => $venue->id, 'seat_map_id' => $seatMap->id]);
        TicketType::factory()->for($event)->create(['is_seated' => true, 'price_zone' => 'front', 'quantity' => 19]);

        $this->actingAs($this->owner)->put(route('organizer.events.schedule', $event), [
            'venue_id' => Venue::factory()->create(['organization_id' => $this->organization->id])->id,
            'starts_at' => now()->addWeek()->format('Y-m-d\TH:i'),
        ])->assertSessionHasNoErrors();

        $type = $event->ticketTypes()->sole();
        $this->assertNull($event->fresh()->seat_map_id);
        $this->assertFalse($type->is_seated);
        $this->assertNull($type->price_zone);
        $this->assertSame(19, $type->quantity);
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
        $event = Event::factory()->for($organization)->create(['plan_id' => $organization->currentPlan()->id, 'waiting_room' => true]);

        $this->actingAs($owner)->put(route('organizer.events.tickets', $event), $this->ticketsPayload([
            ['name' => 'General', 'price' => 50000, 'quantity' => 100],
        ]))->assertSessionHasNoErrors();

        $this->assertSame($expectedAddons, $event->addons()->pluck('slug')->all());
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
        $this->assertTrue($event->fee_snapshot['gateway_on_ticket_price']);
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
        config(['features.refunds' => true]);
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

    public function test_events_cannot_be_cancelled_while_refunds_are_switched_off(): void
    {
        config(['features.refunds' => false]);
        EventFacade::fake([EventCancelled::class]);
        $event = Event::factory()->published()->for($this->organization)->create();

        $this->actingAs($this->owner)
            ->post(route('organizer.events.cancel', $event), ['reason' => 'The headliner fell ill.'])
            ->assertNotFound();
        $this->get(route('organizer.events.index'))->assertInertia(fn (Assert $page) => $page->where('refunds_enabled', false));
        $this->get(route('events.show', $event))->assertInertia(fn (Assert $page) => $page->where('refunds_enabled', false));

        $this->assertSame(EventStatus::Published, $event->fresh()->status);
        EventFacade::assertNotDispatched(EventCancelled::class);
    }

    public function test_a_draft_cannot_be_cancelled(): void
    {
        config(['features.refunds' => true]);
        EventFacade::fake([EventCancelled::class]);
        $event = $this->draft();

        $this->actingAs($this->owner)->post(route('organizer.events.cancel', $event), ['reason' => 'Changed my mind entirely.'])->assertSessionHasErrors('event');

        EventFacade::assertNotDispatched(EventCancelled::class);
    }

    public function test_duplicating_copies_tickets_into_a_fresh_draft(): void
    {
        $event = Event::factory()->published()->for($this->organization)->create(['fee_snapshot' => ['plan' => 'growth'], 'rotating_qr' => true, 'sales_end_at' => now()->addDay()]);
        TicketType::factory()->for($event)->create(['name' => 'VIP', 'quantity_sold' => 40, 'sales_end_at' => now()->addDay()]);

        $this->actingAs($this->owner)->post(route('organizer.events.duplicate', $event));

        $copy = Event::latest('id')->first();
        $this->assertFalse($copy->is($event));
        $this->assertSame(EventStatus::Draft, $copy->status);
        $this->assertNull($copy->fee_snapshot);
        $this->assertNotSame($event->slug, $copy->slug);
        $this->assertSame(['VIP'], $copy->ticketTypes()->pluck('name')->all());
        $this->assertSame(0, $copy->ticketTypes()->sole()->quantity_sold);
        $this->assertFalse($copy->rotating_qr);
        $this->assertNull($copy->sales_end_at, 'Old sale dates would quietly keep the copy off sale.');
        $this->assertNull($copy->ticketTypes()->sole()->sales_end_at);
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

    public function test_the_checklist_says_when_only_the_description_is_too_short(): void
    {
        $event = $this->readyEvent();
        $event->update(['description' => '<p>Dhaka Night</p>']);

        $this->actingAs($this->owner)->get(route('organizer.events.edit', [$event, 'publish']))
            ->assertInertia(fn (Assert $page) => $page->where('checklist', fn ($checklist) => collect($checklist)->where('done', false)->pluck('label')->all() === ['Write a full description of at least 20 characters']));
    }

    public function test_the_checklist_names_a_start_time_that_has_passed(): void
    {
        $this->travelTo('2026-12-14 07:46:00');
        $event = $this->readyEvent();
        $event->update(['starts_at' => '2026-12-14 06:38:00', 'ends_at' => '2026-12-17 06:38:00']);

        $this->actingAs($this->owner)->get(route('organizer.events.edit', [$event, 'publish']))
            ->assertInertia(fn (Assert $page) => $page->where('checklist', fn ($checklist) => collect($checklist)->where('done', false)->pluck('label')->all() === ['Choose a later start: 14 Dec 2026, 12:38 pm has already passed']));
    }

    public function test_a_published_event_that_is_running_keeps_its_schedule_tick(): void
    {
        $this->travelTo('2026-12-17 07:14:00');
        $event = $this->readyEvent();
        $event->update(['status' => EventStatus::Published, 'starts_at' => '2026-12-15 06:38:00', 'ends_at' => '2026-12-18 06:38:00']);

        $this->actingAs($this->owner)->get(route('organizer.events.edit', [$event, 'schedule']))
            ->assertInertia(fn (Assert $page) => $page->where('checklist', fn ($checklist) => collect($checklist)->where('done', false)->isEmpty()));
    }

    public function test_an_event_is_published_without_a_cover(): void
    {
        $event = $this->readyEvent();
        $this->assertFalse($event->hasMedia('cover'));

        $this->actingAs($this->owner)->post(route('organizer.events.publish', $event))->assertSessionHasNoErrors();

        $this->assertNotSame(EventStatus::Draft, $event->fresh()->status);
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

        return $event;
    }

    /**
     * @param  list<array<string, mixed>>  $ticketTypes
     * @return array<string, mixed>
     */
    private function ticketsPayload(array $ticketTypes): array
    {
        return [
            'ticket_types' => array_map(fn (array $type) => $type + ['min_per_order' => 1, 'max_per_order' => 10], $ticketTypes),
        ];
    }

    /**
     * @param  list<array<string, mixed>>  $promoCodes
     */
    private function savePromoCodes(Event $event, array $promoCodes): TestResponse
    {
        return $this->actingAs($this->owner)->put(route('organizer.events.tickets', $event), ['promo_codes' => $promoCodes] + $this->ticketsPayload([['name' => 'General', 'price' => 100000, 'quantity' => 10]]));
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
