<?php

namespace Tests\Feature\Organizer;

use App\Enums\EventStatus;
use App\Enums\OrganizationRole;
use App\Models\Event;
use App\Models\Organization;
use App\Models\PayoutAccount;
use App\Models\Plan;
use App\Models\Seat;
use App\Models\Subscription;
use App\Models\User;
use App\Models\Venue;
use App\Support\SeatMaps\SeatMapLayout;
use App\Support\SeatMaps\SeatMapWriter;
use Database\Seeders\BillingSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class SeatMapDesignerTest extends TestCase
{
    use RefreshDatabase;

    private User $owner;

    private Organization $organization;

    private Venue $venue;

    protected function setUp(): void
    {
        parent::setUp();

        $this->seed(BillingSeeder::class);
        $this->owner = User::factory()->create();
        $this->organization = Organization::factory()->withMember(OrganizationRole::Owner, $this->owner)->create(['kyc_submitted_at' => now()]);
        PayoutAccount::factory()->for($this->organization)->create();
        Subscription::factory()->for($this->organization)->for(Plan::firstWhere('slug', 'growth'))->create();
        $this->venue = Venue::factory()->create(['organization_id' => $this->organization->id]);
    }

    public function test_saving_a_layout_generates_seats_and_links_the_draft_event(): void
    {
        $event = Event::factory()->for($this->organization)->create(['venue_id' => $this->venue->id]);

        $response = $this->actingAs($this->owner)->post(route('organizer.seat-maps.store', $this->venue), [
            'name' => 'Main hall',
            'layout' => $this->layout(['A1' => 'accessible', 'A2' => 'blocked', 'B3' => 'removed']),
            'return_to' => $event->ulid,
        ]);

        $response->assertRedirect(route('organizer.events.edit', [$event, 'tickets']));
        $seatMap = $this->venue->seatMaps()->sole();
        $this->assertSame(19, $seatMap->seat_count, '2 rows × 10 seats, one removed.');
        $this->assertTrue(Seat::where('label', 'A1')->sole()->is_accessible);
        $this->assertTrue(Seat::where('label', 'A2')->sole()->is_blocked);
        $this->assertNull(Seat::firstWhere('label', 'B3'));
        $this->assertSame($seatMap->id, $event->fresh()->seat_map_id);
    }

    public function test_sections_with_the_same_seat_labels_are_rejected(): void
    {
        $layout = $this->layout();
        $layout['sections'][] = ['id' => 'b', 'name' => 'Balcony'] + $layout['sections'][0];

        $this->actingAs($this->owner)
            ->post(route('organizer.seat-maps.store', $this->venue), ['name' => 'Main hall', 'layout' => $layout])
            ->assertSessionHasErrors('sections');

        $this->assertSame(0, $this->venue->seatMaps()->count());
    }

    public function test_a_section_must_use_a_defined_price_zone(): void
    {
        $layout = $this->layout();
        $layout['sections'][0]['zone'] = 'vip';

        $this->actingAs($this->owner)
            ->post(route('organizer.seat-maps.store', $this->venue), ['name' => 'Main hall', 'layout' => $layout])
            ->assertSessionHasErrors('sections.0.zone');
    }

    public function test_editing_a_map_used_by_a_live_event_saves_a_new_version(): void
    {
        $seatMap = app(SeatMapWriter::class)->create($this->venue, 'Main hall', SeatMapLayout::fromArray($this->layout()));
        $live = Event::factory()->published()->for($this->organization)->create(['venue_id' => $this->venue->id, 'seat_map_id' => $seatMap->id]);
        $draft = Event::factory()->for($this->organization)->create(['venue_id' => $this->venue->id, 'seat_map_id' => $seatMap->id]);

        $this->actingAs($this->owner)->put(route('organizer.seat-maps.update', [$this->venue, $seatMap]), [
            'name' => 'Main hall',
            'layout' => $this->layout(['A1' => 'removed']),
        ])->assertSessionHasNoErrors();

        $next = $this->venue->seatMaps()->where('version', 2)->sole();
        $this->assertSame(20, $seatMap->fresh()->seat_count, 'The live map is untouched.');
        $this->assertSame(19, $next->seat_count);
        $this->assertSame($seatMap->id, $live->fresh()->seat_map_id);
        $this->assertSame($next->id, $draft->fresh()->seat_map_id);
        $this->assertSame(EventStatus::Published, $live->fresh()->status);
    }

    public function test_editing_an_unused_map_updates_it_in_place(): void
    {
        $seatMap = app(SeatMapWriter::class)->create($this->venue, 'Main hall', SeatMapLayout::fromArray($this->layout()));

        $this->actingAs($this->owner)->put(route('organizer.seat-maps.update', [$this->venue, $seatMap]), [
            'name' => 'Main hall',
            'layout' => $this->layout(['A1' => 'removed']),
        ])->assertSessionHasNoErrors();

        $this->assertSame(1, $this->venue->seatMaps()->count());
        $this->assertSame(19, $seatMap->fresh()->seat_count);
        $this->assertSame(19, $seatMap->seats()->count());
    }

    public function test_shared_venues_cannot_be_designed_by_organizers(): void
    {
        $shared = Venue::factory()->create(['organization_id' => null]);

        $this->actingAs($this->owner)->get(route('organizer.seat-maps.create', $shared))->assertForbidden();
        $this->actingAs($this->owner)->post(route('organizer.seat-maps.store', $shared), ['name' => 'Hall', 'layout' => $this->layout()])->assertForbidden();
    }

    public function test_row_labels_continue_past_z(): void
    {
        $this->assertSame('B', SeatMapLayout::rowLabel('A', 1));
        $this->assertSame('AA', SeatMapLayout::rowLabel('Z', 1));
        $this->assertSame('AC', SeatMapLayout::rowLabel('Y', 4));
    }

    /**
     * Two rows of ten seats in one "standard" zone.
     *
     * @param  array<string, string>  $seats
     * @return array<string, mixed>
     */
    private function layout(array $seats = []): array
    {
        return [
            'width' => 800,
            'height' => 600,
            'stage' => ['label' => 'Stage', 'x' => 200, 'y' => 20, 'w' => 400, 'h' => 50],
            'zones' => [['key' => 'standard', 'name' => 'Standard', 'color' => '#2563eb']],
            'sections' => [
                ['id' => 'a', 'name' => 'Stalls', 'zone' => 'standard', 'x' => 100, 'y' => 120, 'rows' => 2, 'seats_per_row' => 10, 'first_row' => 'A', 'first_number' => 1, 'seat_spacing' => 30, 'row_spacing' => 30, 'seats' => $seats],
            ],
        ];
    }
}
