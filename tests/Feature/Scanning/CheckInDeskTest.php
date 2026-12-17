<?php

namespace Tests\Feature\Scanning;

use App\Enums\OrganizationRole;
use App\Enums\TicketStatus;
use App\Models\Event;
use App\Models\Organization;
use App\Models\ScanLog;
use App\Models\Ticket;
use App\Models\TicketType;
use App\Models\User;
use App\Support\Tickets\RotatingCode;
use App\Support\Tickets\TicketNumbers;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Testing\TestResponse;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

class CheckInDeskTest extends TestCase
{
    use RefreshDatabase;

    private Organization $organization;

    private Event $event;

    protected function setUp(): void
    {
        parent::setUp();

        $this->freezeSecond();
        $this->organization = Organization::factory()->onboarded()->verified()->create();
        $this->event = Event::factory()->published()->for($this->organization)->create(['title' => 'Dhaka Night', 'rotating_qr' => true]);
        $this->actingAs($this->member(OrganizationRole::Scanner));
    }

    public function test_a_live_code_checks_in_once_only(): void
    {
        $ticket = $this->ticket();

        $this->scan($this->liveCode($ticket))->assertJson(['result' => 'valid', 'ticket' => ['number' => 'DN-01']]);
        $enteredAt = $ticket->fresh()->checked_in_at;
        $this->assertSame(TicketStatus::Used, $ticket->fresh()->status);

        $this->travel(5)->minutes();
        $this->scan($this->liveCode($ticket))->assertJson(['result' => 'already_used']);
        $this->scan('DN-01', confirmed: true)->assertJson(['result' => 'already_used']);

        $this->assertTrue($enteredAt->equalTo($ticket->fresh()->checked_in_at), 'the first entry time is kept');
    }

    public function test_a_screenshot_of_a_live_code_is_refused(): void
    {
        $ticket = $this->ticket();
        $screenshot = $this->liveCode($ticket);
        $this->travel(5)->minutes();

        $this->scan($screenshot)->assertJson(['result' => 'expired']);

        $this->assertSame(TicketStatus::Valid, $ticket->fresh()->status);
    }

    #[DataProvider('refusedTickets')]
    public function test_tickets_that_may_not_enter_are_refused(string $case, string $result): void
    {
        $code = match ($case) {
            'cancelled' => $this->liveCode($this->ticket(['status' => TicketStatus::Void])),
            'other event' => $this->liveCode(Ticket::factory()->create()),
            'made up' => 'hello',
        };

        $response = $this->scan($code)->assertJson(['result' => $result]);

        if ($case === 'other event') {
            $response->assertJson(['ticket' => null]);
        }
    }

    /**
     * @return array<string, array{string, string}>
     */
    public static function refusedTickets(): array
    {
        return ['cancelled' => ['cancelled', 'void'], 'other event' => ['other event', 'wrong_event'], 'made up' => ['made up', 'invalid']];
    }

    public function test_a_typed_number_shows_the_person_before_letting_them_in(): void
    {
        $ticket = $this->ticket(['holder_name' => 'Nusrat Jahan', 'holder_phone' => '+8801712345678', 'holder_email' => 'nusrat@example.com']);

        $this->scan('dn 1')->assertJson(['result' => 'confirm', 'ticket' => ['number' => 'DN-01', 'holder' => 'Nusrat Jahan', 'phone' => '+8801712345678', 'email' => 'nusrat@example.com']]);
        $this->assertSame(TicketStatus::Valid, $ticket->fresh()->status);
        $this->assertSame(0, ScanLog::count());

        $this->scan('DN-01', confirmed: true)->assertJson(['result' => 'valid', 'ticket' => ['phone' => null, 'email' => null]]);
        $this->assertSame(TicketStatus::Used, $ticket->fresh()->status);
        $this->assertSame('DN-01', ScanLog::sole()->scanned_code);

        $this->scan('DN-01', confirmed: true)->assertJson(['result' => 'already_used', 'ticket' => ['phone' => '+8801712345678', 'email' => 'nusrat@example.com']]);
    }

    public function test_nobody_is_checked_in_once_the_event_has_ended(): void
    {
        $this->event->update(['starts_at' => now()->subHours(5), 'ends_at' => now()->subMinute()]);
        $ticket = $this->ticket();

        $this->scan($this->liveCode($ticket))->assertJson(['result' => 'event_ended', 'ticket' => null]);
        $this->scan('DN-01')->assertJson(['result' => 'event_ended']);
        $this->scan('DN-01', confirmed: true)->assertJson(['result' => 'event_ended']);

        $this->assertSame(TicketStatus::Valid, $ticket->fresh()->status);
        $this->assertSame(3, ScanLog::where('result', 'event_ended')->count());
        $this->get(route('organizer.check-in.show', $this->event->ulid))
            ->assertInertia(fn ($page) => $page->where('canScan', false)->where('hasEnded', true));
    }

    public function test_a_running_event_still_checks_people_in_until_its_end_time(): void
    {
        $this->event->update(['starts_at' => now()->subHours(3), 'ends_at' => now()->addMinute()]);

        $this->scan($this->liveCode($this->ticket()))->assertJson(['result' => 'valid']);
    }

    public function test_another_organizations_event_cannot_be_scanned(): void
    {
        $other = Event::factory()->published()->create();

        $this->postJson(route('organizer.check-in.scan', $other->ulid), ['code' => 'x'])->assertNotFound();
    }

    public function test_ticket_numbers_count_up_and_never_repeat_across_events_with_the_same_initials(): void
    {
        $this->assertSame('DN-01', $this->ticket()->number);
        $this->assertSame('DN-02', $this->ticket()->number);

        $namesake = Event::factory()->published()->for($this->organization)->create(['title' => 'Desert Nights']);
        $this->assertSame('DN2-01', $this->ticket(event: $namesake)->number);

        $this->event->update(['title' => 'A New Name']);
        $this->assertSame('DN-03', $this->ticket()->number, 'the prefix stays when the event is renamed');
    }

    #[DataProvider('titles')]
    public function test_prefixes_come_from_the_title(string $title, string $initials): void
    {
        $this->assertSame($initials, TicketNumbers::initials($title));
    }

    /**
     * @return array<string, array{string, string}>
     */
    public static function titles(): array
    {
        return [
            'two words' => ['Dhaka Night', 'DN'],
            'one word' => ['Concert', 'CON'],
            'long title' => ['Stand-up Night: Traffic Jam Edition', 'SUNT'],
            'year left out' => ['Winter Fest 2026', 'WF'],
            'no letters' => ['2026', 'TK'],
        ];
    }

    private function scan(string $code, bool $confirmed = false): TestResponse
    {
        return $this->postJson(route('organizer.check-in.scan', $this->event->ulid), ['code' => $code, 'confirmed' => $confirmed])->assertOk();
    }

    private function liveCode(Ticket $ticket): string
    {
        return RotatingCode::payload($ticket, now());
    }

    /**
     * @param  array<string, mixed>  $attributes
     */
    private function ticket(array $attributes = [], ?Event $event = null): Ticket
    {
        $event ??= $this->event;
        $type = TicketType::firstOrCreate(['event_id' => $event->id], TicketType::factory()->raw(['event_id' => $event->id]));

        return Ticket::factory()->for($event)->for($type)->create($attributes);
    }

    private function member(OrganizationRole $role): User
    {
        $user = User::factory()->create();
        $this->organization->members()->attach($user, ['role' => $role]);

        if ($role === OrganizationRole::Scanner) {
            $this->event->scanners()->attach($user);
        }

        return $user;
    }
}
