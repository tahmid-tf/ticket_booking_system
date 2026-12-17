<?php

namespace Tests\Feature\Organizer;

use App\Enums\OrganizationRole;
use App\Models\Organization;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Illuminate\Testing\TestResponse;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

class MapLinkTest extends TestCase
{
    use RefreshDatabase;

    private const SHORT_LINK = 'https://maps.app.goo.gl/DQVAo1ebxJPsXdMi6';

    private const PLACE = 'https://www.google.com/maps/place/Paikpara,+Dhaka';

    public function test_a_short_link_gives_the_exact_place_and_not_the_middle_of_the_map(): void
    {
        Http::fake([self::SHORT_LINK => Http::response('', 302, ['Location' => self::PLACE.'/@23.7874064,90.3609304,16z/data=!3m1!4b1!4m6!3m5!1s0x3755c0c717d1700f:0x390f3f9ceafaa4a5!8m2!3d23.7881532!4d90.3595372!16s'])]);

        $this->paste(self::SHORT_LINK)->assertOk()->assertExactJson([
            'latitude' => 23.788153,
            'longitude' => 90.359537,
            'map_place' => 'Paikpara, Dhaka',
            'map_url' => self::SHORT_LINK,
        ]);
    }

    public function test_a_link_with_only_a_place_id_is_looked_up(): void
    {
        Http::fake([
            self::SHORT_LINK => Http::response('', 302, ['Location' => self::PLACE.'/data=!4m2!3m1!1s0x3755c0c717d1700f:0x8ddca9ee380ef7e0']),
            'https://www.google.com/maps/embed*!4s10222232094831998944' => Http::response('initEmbed([null,[[[7301.75,90.3609304,23.78740645],[0,0,0]]]])'),
        ]);

        $this->paste(self::SHORT_LINK)->assertOk()->assertJson(['latitude' => 23.787406, 'longitude' => 90.36093, 'map_place' => 'Paikpara, Dhaka']);
    }

    /**
     * @return array<string, array{string, ?string}>
     */
    public static function fullLinks(): array
    {
        return [
            'coordinates in the query' => ['https://www.google.com/maps?q=23.788153,90.359537', null],
            'search for coordinates' => ['https://www.google.com/maps/search/23.788153,+90.359537?entry=tts', null],
            'dropped pin' => ['https://www.google.com/maps/place/23%C2%B047\'17.4%22N+90%C2%B021\'34.3%22E/@23.7,90.3,17z/data=!8m2!3d23.788153!4d90.359537', null],
            'local domain' => ['https://www.google.com.bd/maps/place/Paikpara/@23.788153,90.359537,16z', 'Paikpara'],
            'without https' => ['maps.google.com/?q=23.788153,90.359537', null],
            'inside shared text' => ["Paikpara\nhttps://www.google.com/maps/place/Paikpara/@23.788153,90.359537,16z", 'Paikpara'],
        ];
    }

    #[DataProvider('fullLinks')]
    public function test_full_links_are_read_without_calling_google(string $link, ?string $place): void
    {
        Http::fake();

        $this->paste($link)->assertOk()->assertJson(['latitude' => 23.788153, 'longitude' => 90.359537, 'map_place' => $place]);

        Http::assertNothingSent();
    }

    /**
     * @return array<string, array{string}>
     */
    public static function otherAddresses(): array
    {
        return [
            'another site' => ['https://example.com/maps/@23.7,90.3,16z'],
            'look-alike domain' => ['https://www.google.com.evil.test/maps/@23.7,90.3,16z'],
            'Google as the user name' => ['https://maps.app.goo.gl@evil.test/abc'],
            'local address' => ['http://127.0.0.1/maps/@23.7,90.3,16z'],
            'not a link' => ['Army Stadium'],
        ];
    }

    #[DataProvider('otherAddresses')]
    public function test_other_addresses_are_refused_and_never_called(string $link): void
    {
        Http::fake();

        $this->paste($link)->assertJsonValidationErrors(['url' => 'Paste a link shared from Google Maps.']);

        Http::assertNothingSent();
    }

    public function test_a_short_link_is_not_followed_to_another_site(): void
    {
        Http::fake([self::SHORT_LINK => Http::response('', 302, ['Location' => 'http://169.254.169.254/latest'])]);

        $this->paste(self::SHORT_LINK)->assertJsonValidationErrors(['url' => 'We could not find a place in this link.']);

        Http::assertSentCount(1);
    }

    public function test_a_place_outside_bangladesh_is_refused(): void
    {
        $this->paste('https://www.google.com/maps/place/Eiffel+Tower/@48.8583701,2.2944813,17z')
            ->assertJsonValidationErrors(['url' => 'Choose a place inside Bangladesh.']);
    }

    public function test_guests_cannot_look_up_links(): void
    {
        $this->postJson(route('organizer.map-link'), ['url' => self::SHORT_LINK])->assertUnauthorized();
    }

    private function paste(string $link): TestResponse
    {
        $owner = User::factory()->create();
        Organization::factory()->withMember(OrganizationRole::Owner, $owner)->create(['kyc_submitted_at' => now()]);

        return $this->actingAs($owner)->postJson(route('organizer.map-link'), ['url' => $link]);
    }
}
