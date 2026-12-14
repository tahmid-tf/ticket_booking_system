<?php

namespace Tests\Feature\Scanning;

use App\Enums\OrganizationRole;
use App\Enums\ScanResult;
use App\Enums\TicketStatus;
use App\Events\CheckInRecorded;
use App\Models\Event;
use App\Models\Organization;
use App\Models\PayoutAccount;
use App\Models\Plan;
use App\Models\ScanLog;
use App\Models\ScannerDevice;
use App\Models\Subscription;
use App\Models\Ticket;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Event as EventFacade;
use Illuminate\Support\Str;
use Illuminate\Testing\TestResponse;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\Feature\Tickets\IssuesTickets;
use Tests\TestCase;

class ScannerTest extends TestCase
{
    use IssuesTickets, RefreshDatabase;

    private Ticket $ticket;

    private Event $event;

    private string $token;

    protected function setUp(): void
    {
        parent::setUp();

        $this->ticket = $this->paidOrder(eventAttributes: ['rotating_qr' => false])->tickets()->sole();
        $this->event = $this->ticket->event;
        $this->token = $this->registerDevice($this->event->organization);
    }

    public function test_a_team_member_with_the_scanner_role_registers_a_device(): void
    {
        $scanner = User::factory()->create();
        $organization = Organization::factory()->onboarded()->withMember(OrganizationRole::Scanner, $scanner)->create();

        $response = $this->actingAs($scanner)->postJson(route('scan.devices.store'), ['name' => 'Main gate 1'])->assertCreated();

        $device = ScannerDevice::where('organization_id', $organization->id)->sole();
        $this->assertSame('Main gate 1', $device->name);
        $this->assertSame($scanner->id, $device->user_id);
        $this->assertTrue($device->tokens()->sole()->can('scan'));
        $this->assertNotEmpty($response->json('token'));
    }

    public function test_registering_a_device_requires_signing_in(): void
    {
        $this->postJson(route('scan.devices.store'), ['name' => 'Gate'])->assertUnauthorized();
    }

    public function test_the_scanner_page_opens_without_signing_in(): void
    {
        $this->get(route('scan'))->assertOk();
    }

    public function test_the_scanner_api_rejects_requests_without_a_device_token(): void
    {
        $this->getJson(route('api.scanner.events'))->assertUnauthorized();
    }

    public function test_the_scanner_api_rejects_a_users_own_api_token(): void
    {
        $user = User::factory()->create();
        $this->event->organization->members()->attach($user, ['role' => OrganizationRole::Owner]);

        $this->withToken($user->createToken('cli', ['*'])->plainTextToken)->getJson(route('api.scanner.events'))->assertUnauthorized();
    }

    public function test_a_revoked_device_is_cut_off(): void
    {
        $owner = User::factory()->create();
        $this->event->organization->members()->attach($owner, ['role' => OrganizationRole::Owner]);
        $this->onboard($this->event->organization);
        $device = ScannerDevice::sole();

        $this->actingAs($owner)->delete(route('organizer.scanner-devices.revoke', $device->ulid))->assertRedirect();

        $this->assertNotNull($device->fresh()->revoked_at);
        $this->assertSame(0, $device->tokens()->count());
        $this->app['auth']->forgetGuards();
        $this->withToken($this->token)->getJson(route('api.scanner.events'))->assertUnauthorized();
    }

    public function test_the_device_lists_upcoming_events_of_its_organization_only(): void
    {
        Event::factory()->published()->create(['starts_at' => now()->addDays(3)]);

        $this->withToken($this->token)->getJson(route('api.scanner.events'))
            ->assertOk()
            ->assertJsonCount(1, 'events')
            ->assertJsonPath('events.0.ulid', $this->event->ulid);
    }

    public function test_the_manifest_holds_the_event_key_and_every_ticket(): void
    {
        $response = $this->withToken($this->token)->getJson(route('api.scanner.manifest', $this->event->ulid))->assertOk();

        $this->assertTrue($response->json('full'));
        $this->assertSame($this->event->ticket_secret, $response->json('event.secret'));
        $this->assertSame([[
            'u' => $this->ticket->ulid,
            's' => $this->ticket->short_code,
            't' => $this->ticket->ticket_type_id,
            'n' => 'Rahim Uddin',
            'seat' => null,
            'st' => 'valid',
            'ci' => null,
            'g' => null,
        ]], $response->json('tickets'));
    }

    public function test_a_delta_manifest_only_sends_tickets_changed_since_the_last_sync(): void
    {
        $this->travel(5)->minutes();
        $this->ticket->update(['status' => TicketStatus::Void]);

        $response = $this->withToken($this->token)->getJson(route('api.scanner.manifest', $this->event->ulid).'?since='.urlencode(now()->subMinute()->toIso8601String()))->assertOk();

        $this->assertFalse($response->json('full'));
        $this->assertSame([$this->ticket->ulid], array_column($response->json('tickets'), 'u'));
    }

    public function test_the_manifest_of_another_organizations_event_is_not_found(): void
    {
        $other = Event::factory()->published()->create();

        $this->withToken($this->token)->getJson(route('api.scanner.manifest', $other->ulid))->assertNotFound();
    }

    public function test_a_first_scan_admits_the_ticket(): void
    {
        $response = $this->sync([$this->scan($this->ticket->qrPayload())]);

        $response->assertOk()->assertJsonPath('results.0.result', 'valid')->assertJsonPath('results.0.conflict', false);
        $this->assertSame(TicketStatus::Used, $this->ticket->fresh()->status);
        $this->assertSame(ScanResult::Valid, ScanLog::sole()->result);
    }

    public function test_a_second_scan_is_already_used_and_flags_a_conflict_when_the_gate_let_them_in(): void
    {
        $this->sync([$this->scan($this->ticket->qrPayload())]);

        $this->sync([$this->scan($this->ticket->qrPayload(), ['local_result' => 'valid'])])
            ->assertJsonPath('results.0.result', 'already_used')
            ->assertJsonPath('results.0.conflict', true);
    }

    public function test_a_scan_synced_twice_is_stored_once(): void
    {
        $scan = $this->scan($this->ticket->qrPayload());

        $this->sync([$scan]);
        $this->sync([$scan])->assertJsonPath('results.0.result', 'valid');

        $this->assertSame(1, ScanLog::count());
    }

    public function test_the_earliest_scan_wins_when_an_offline_scan_syncs_late(): void
    {
        $this->sync([$this->scan($this->ticket->qrPayload(), ['scanned_at' => now()->toIso8601String()])]);

        $this->sync([$this->scan($this->ticket->qrPayload(), ['scanned_at' => now()->subMinutes(5)->toIso8601String(), 'offline' => true])])
            ->assertJsonPath('results.0.result', 'valid');

        $this->assertSame([ScanResult::AlreadyUsed, ScanResult::Valid], ScanLog::orderBy('id')->pluck('result')->all());
        $this->assertSame(now()->subMinutes(5)->timestamp, $this->ticket->fresh()->checked_in_at->timestamp);
    }

    public function test_a_device_clock_far_in_the_future_is_clamped(): void
    {
        $this->sync([$this->scan($this->ticket->qrPayload(), ['scanned_at' => now()->addDay()->toIso8601String()])]);

        $this->assertTrue(ScanLog::sole()->scanned_at->lte(now()->addMinutes(5)));
    }

    /**
     * @return array<string, array{\Closure(Ticket): string, string}>
     */
    public static function codes(): array
    {
        return [
            'barcode short code' => [fn (Ticket $ticket) => $ticket->short_code, 'valid'],
            'forged signature' => [fn (Ticket $ticket) => 'T1.'.$ticket->ulid.'.'.str_repeat('0', 16), 'invalid'],
            'unknown short code' => [fn () => '000000000000', 'invalid'],
            'random text' => [fn () => 'hello', 'invalid'],
        ];
    }

    /**
     * @param  \Closure(Ticket): string  $code
     */
    #[DataProvider('codes')]
    public function test_scanned_codes_are_resolved(\Closure $code, string $expected): void
    {
        $this->sync([$this->scan($code($this->ticket))])->assertJsonPath('results.0.result', $expected);
    }

    public function test_a_ticket_for_another_event_of_the_organization_is_wrong_event(): void
    {
        $otherEvent = Event::factory()->published()->for($this->event->organization)->create();

        $this->withToken($this->token)
            ->postJson(route('api.scanner.sync', $otherEvent->ulid), ['scans' => [$this->scan($this->ticket->qrPayload())]])
            ->assertJsonPath('results.0.result', 'wrong_event');

        $this->assertSame(TicketStatus::Valid, $this->ticket->fresh()->status);
    }

    public function test_a_transferred_ticket_is_void(): void
    {
        $this->ticket->update(['status' => TicketStatus::Transferred]);

        $this->sync([$this->scan($this->ticket->qrPayload())])->assertJsonPath('results.0.result', 'void');
    }

    public function test_a_gate_of_another_event_is_not_recorded(): void
    {
        $foreignGate = Event::factory()->create()->gates()->create(['name' => 'Elsewhere']);

        $this->sync([$this->scan($this->ticket->qrPayload(), ['gate_id' => $foreignGate->id])]);

        $this->assertNull(ScanLog::sole()->gate_id);
    }

    public function test_a_synced_scan_tells_the_live_dashboard_once(): void
    {
        EventFacade::fake([CheckInRecorded::class]);
        $scan = $this->scan($this->ticket->qrPayload());

        $this->sync([$scan])->assertOk();
        $this->sync([$scan])->assertOk();

        EventFacade::assertDispatchedTimes(CheckInRecorded::class, 1);
        EventFacade::assertDispatched(CheckInRecorded::class, fn (CheckInRecorded $event) => $event->broadcastOn()->name === "private-organizer.event.{$this->event->ulid}");
    }

    private function registerDevice(Organization $organization): string
    {
        $device = ScannerDevice::create(['organization_id' => $organization->id, 'name' => 'Gate phone']);

        return $device->createToken('scanner', ['scan'])->plainTextToken;
    }

    private function onboard(Organization $organization): void
    {
        $organization->update(['kyc_submitted_at' => now()]);
        PayoutAccount::factory()->for($organization)->create();
        Subscription::factory()->for($organization)->for(Plan::factory())->create();
    }

    /**
     * @param  array<string, mixed>  $overrides
     * @return array<string, mixed>
     */
    private function scan(string $code, array $overrides = []): array
    {
        return [
            'ulid' => strtolower((string) Str::ulid()),
            'code' => $code,
            'scanned_at' => now()->toIso8601String(),
            'offline' => false,
            ...$overrides,
        ];
    }

    /**
     * @param  list<array<string, mixed>>  $scans
     */
    private function sync(array $scans): TestResponse
    {
        return $this->withToken($this->token)->postJson(route('api.scanner.sync', $this->event->ulid), ['scans' => $scans]);
    }
}
