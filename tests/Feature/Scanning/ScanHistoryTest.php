<?php

namespace Tests\Feature\Scanning;

use App\Enums\OrganizationRole;
use App\Enums\ScanResult;
use App\Models\Event;
use App\Models\Organization;
use App\Models\ScanLog;
use App\Models\Ticket;
use App\Models\TicketType;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Str;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

class ScanHistoryTest extends TestCase
{
    use RefreshDatabase;

    private Organization $organization;

    protected function setUp(): void
    {
        parent::setUp();

        $this->organization = Organization::factory()->onboarded()->verified()->create();
        $scanner = User::factory()->create(['name' => 'Gate Staff']);
        $this->organization->members()->attach($scanner, ['role' => OrganizationRole::Scanner]);
        $this->actingAs($scanner);

        $dhaka = $this->event($this->organization, 'Dhaka Night');
        $jazz = $this->event($this->organization, 'Jazz Fest');
        $nusrat = $this->ticket($dhaka, 'Nusrat Jahan');
        $karim = $this->ticket($dhaka, 'Karim Ahmed');
        $salma = $this->ticket($jazz, 'Salma Begum');

        $this->log($dhaka, $nusrat, ScanResult::Valid, 40);
        $this->log($jazz, $salma, ScanResult::Valid, 30);
        $this->log($dhaka, $karim, ScanResult::Valid, 20);
        $this->log($dhaka, $nusrat, ScanResult::AlreadyUsed, 10);
    }

    /**
     * @param  array<string, string>  $filters
     * @param  list<string>  $numbers
     */
    #[DataProvider('filters')]
    public function test_check_ins_can_be_filtered_searched_and_sorted(array $filters, array $numbers): void
    {
        $this->assertSame($numbers, array_column($this->scans($filters), 'number'));
    }

    /**
     * @return array<string, array{array<string, string>, list<string>}>
     */
    public static function filters(): array
    {
        return [
            'latest first by default' => [[], ['DN-01', 'DN-02', 'JF-01', 'DN-01']],
            'oldest first' => [['sort' => 'time', 'direction' => 'asc'], ['DN-01', 'JF-01', 'DN-02', 'DN-01']],
            'by name' => [['sort' => 'name', 'direction' => 'asc'], ['DN-02', 'DN-01', 'DN-01', 'JF-01']],
            'by event' => [['sort' => 'event', 'direction' => 'desc'], ['JF-01', 'DN-01', 'DN-02', 'DN-01']],
            'by ticket number' => [['sort' => 'number', 'direction' => 'asc'], ['DN-01', 'DN-01', 'DN-02', 'JF-01']],
            'checked in' => [['result' => 'valid'], ['DN-02', 'JF-01', 'DN-01']],
            'already checked in' => [['result' => 'already_used'], ['DN-01']],
            'part of a name' => [['search' => 'karim'], ['DN-02']],
            'a ticket number' => [['search' => 'dn-02'], ['DN-02']],
        ];
    }

    public function test_check_ins_can_be_limited_to_one_event(): void
    {
        $scans = $this->scans(['event' => Event::firstWhere('title', 'Jazz Fest')->ulid]);

        $this->assertSame(['JF-01'], array_column($scans, 'number'));
        $this->assertSame('Gate Staff', $scans[0]['by']);
    }

    public function test_ticket_numbers_past_99_sort_in_counting_order(): void
    {
        $event = Event::firstWhere('title', 'Dhaka Night');
        $event->forceFill(['last_ticket_number' => 98])->save();
        $this->log($event, $this->ticket($event, 'A'), ScanResult::Valid, 1);
        $this->log($event, $this->ticket($event, 'B'), ScanResult::Valid, 2);

        $numbers = array_column($this->scans(['sort' => 'number', 'direction' => 'asc', 'event' => $event->ulid]), 'number');

        $this->assertSame(['DN-01', 'DN-01', 'DN-02', 'DN-99', 'DN-100'], $numbers);
    }

    public function test_other_organizers_scans_and_ticket_holders_stay_private(): void
    {
        $other = $this->event(Organization::factory()->onboarded()->verified()->create(), 'Secret Show');
        $outsider = $this->ticket($other, 'Private Person');
        $this->log($other, $outsider, ScanResult::Valid, 1);
        $this->log(Event::firstWhere('title', 'Jazz Fest'), $outsider, ScanResult::WrongEvent, 1);

        $rejected = $this->scans(['result' => 'rejected']);
        $this->assertCount(1, $rejected);
        $this->assertNull($rejected[0]['number']);
        $this->assertNull($rejected[0]['holder']);
        $this->assertSame([], $this->scans(['search' => 'Private']));
        $this->assertCount(5, $this->scans([]));
    }

    /**
     * @param  array<string, string>  $filters
     * @return list<array<string, mixed>>
     */
    private function scans(array $filters): array
    {
        return $this->get(route('organizer.scans.index', $filters))->assertOk()->inertiaProps('scans.data');
    }

    private function event(Organization $organization, string $title): Event
    {
        $event = Event::factory()->published()->for($organization)->create(['title' => $title]);
        TicketType::factory()->for($event)->create();

        if ($organization->is($this->organization)) {
            $event->scanners()->attach(auth()->user());
        }

        return $event;
    }

    private function ticket(Event $event, string $holder): Ticket
    {
        return Ticket::factory()->for($event)->for($event->ticketTypes()->sole())->create(['holder_name' => $holder]);
    }

    private function log(Event $event, Ticket $ticket, ScanResult $result, int $minutesAgo): void
    {
        ScanLog::create([
            'ulid' => strtolower((string) Str::ulid()),
            'event_id' => $event->id,
            'ticket_id' => $ticket->id,
            'user_id' => auth()->id(),
            'scanned_code' => 'code',
            'result' => $result,
            'scanned_at' => now()->subMinutes($minutesAgo),
        ]);
    }
}
