<?php

namespace Tests\Feature\Admin;

use App\Filament\Resources\Venues\Pages\ManageVenues;
use App\Models\City;
use App\Models\Venue;
use Filament\Actions\Testing\TestAction;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Livewire\Livewire;
use Tests\TestCase;

class VenueMapLinkTest extends TestCase
{
    use CreatesStaff, RefreshDatabase;

    private const SHORT_LINK = 'https://maps.app.goo.gl/DQVAo1ebxJPsXdMi6';

    private const PLACE = 'https://www.google.com/maps/place/Paikpara,+Dhaka/@23.7874064,90.3609304,16z/data=!3m1!4b1!4m6!3m5!1s0x3755c0c717d1700f:0x390f3f9ceafaa4a5!8m2!3d23.7881532!4d90.3595372!16s';

    protected function setUp(): void
    {
        parent::setUp();

        $this->signInAsStaff('support');
    }

    public function test_pasting_a_google_maps_link_fills_in_the_location(): void
    {
        Http::fake([self::SHORT_LINK => Http::response('', 302, ['Location' => self::PLACE])]);
        $city = City::factory()->create();

        Livewire::test(ManageVenues::class)
            ->mountAction('create')
            ->fillForm(['name' => 'Paikpara Hall', 'slug' => 'paikpara-hall', 'city_id' => $city->id, 'address' => 'Paikpara, Mirpur', 'map_url' => self::SHORT_LINK])
            ->assertSchemaStateSet(['latitude' => 23.788153, 'longitude' => 90.359537, 'map_place' => 'Paikpara, Dhaka'])
            ->callMountedAction()
            ->assertHasNoActionErrors();

        $venue = Venue::sole();
        $this->assertSame(23.788153, (float) $venue->latitude);
        $this->assertSame(90.359537, (float) $venue->longitude);
        $this->assertSame('Paikpara, Dhaka', $venue->map_place);
        $this->assertSame(self::SHORT_LINK, $venue->map_url);
    }

    public function test_the_map_preview_appears_once_a_place_is_found(): void
    {
        Http::fake([self::SHORT_LINK => Http::response('', 302, ['Location' => self::PLACE])]);

        Livewire::test(ManageVenues::class)
            ->mountAction('create')
            ->assertSchemaComponentHidden('map_preview')
            ->fillForm(['map_url' => self::SHORT_LINK])
            ->assertSchemaComponentVisible('map_preview');
    }

    public function test_an_existing_venue_opens_with_its_location_for_the_map(): void
    {
        $venue = Venue::factory()->create(['latitude' => 23.788153, 'longitude' => 90.359537, 'map_place' => 'Paikpara']);

        Livewire::test(ManageVenues::class)
            ->mountAction(TestAction::make('edit')->table($venue))
            ->assertSchemaStateSet(['latitude' => 23.788153, 'longitude' => 90.359537, 'map_place' => 'Paikpara'])
            ->assertSchemaComponentVisible('map_preview');
    }

    public function test_the_map_shows_a_pin_and_is_left_out_without_a_location(): void
    {
        $this->view('filament.venue-map', ['latitude' => 23.788153, 'longitude' => 90.359537, 'place' => 'Paikpara'])
            ->assertSee('title="Map of Paikpara"', false)
            ->assertSee('q=23.788153%2C90.359537&amp;z=16', false);

        $this->view('filament.venue-map', ['latitude' => null, 'longitude' => null, 'place' => null])
            ->assertDontSee('iframe', false);
    }

    public function test_a_link_that_is_not_a_place_is_refused(): void
    {
        $city = City::factory()->create();

        Livewire::test(ManageVenues::class)
            ->callAction('create', ['name' => 'Hall', 'slug' => 'hall', 'city_id' => $city->id, 'address' => 'Dhaka', 'map_url' => 'https://example.com/somewhere'])
            ->assertHasActionErrors(['map_url']);

        $this->assertSame(0, Venue::count());
    }

    public function test_a_place_outside_bangladesh_is_refused(): void
    {
        $city = City::factory()->create();

        Livewire::test(ManageVenues::class)
            ->callAction('create', ['name' => 'Hall', 'slug' => 'hall', 'city_id' => $city->id, 'address' => 'London', 'map_url' => 'https://www.google.com/maps?q=51.5072,-0.1276'])
            ->assertHasActionErrors(['map_url']);

        $this->assertSame(0, Venue::count());
    }

    public function test_clearing_the_link_removes_the_map_location_but_keeps_the_venue(): void
    {
        $venue = Venue::factory()->create(['latitude' => 23.788153, 'longitude' => 90.359537, 'map_place' => 'Paikpara', 'map_url' => 'https://www.google.com/maps?q=23.788153,90.359537']);

        Livewire::test(ManageVenues::class)
            ->callAction(TestAction::make('edit')->table($venue), ['map_url' => null])
            ->assertHasNoActionErrors();

        $venue->refresh();
        $this->assertNull($venue->latitude);
        $this->assertNull($venue->map_url);
        $this->assertNull($venue->map_place);
    }

    public function test_editing_other_fields_keeps_the_saved_location(): void
    {
        $venue = Venue::factory()->create(['latitude' => 23.788153, 'longitude' => 90.359537, 'map_url' => 'https://www.google.com/maps?q=23.788153,90.359537']);

        Livewire::test(ManageVenues::class)
            ->callAction(TestAction::make('edit')->table($venue), ['capacity' => 900])
            ->assertHasNoActionErrors();

        $venue->refresh();
        $this->assertSame(900, $venue->capacity);
        $this->assertSame(23.788153, (float) $venue->latitude);
    }
}
