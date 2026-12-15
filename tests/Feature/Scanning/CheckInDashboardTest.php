<?php

namespace Tests\Feature\Scanning;

use App\Enums\OrganizationRole;
use App\Enums\ScanResult;
use App\Enums\TicketStatus;
use App\Models\Event;
use App\Models\Organization;
use App\Models\ScanLog;
use App\Models\Ticket;
use App\Models\TicketType;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Broadcast;
use Illuminate\Support\Str;
use Inertia\Testing\AssertableInertia as Assert;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

class CheckInDashboardTest extends TestCase
{
    use RefreshDatabase;

    private Organization $organization;

    private Event $event;

    private TicketType $ticketType;

    protected function setUp(): void
    {
        parent::setUp();

        $this->organization = Organization::factory()->onboarded()->verified()->create();
        $this->event = Event::factory()->published()->for($this->organization)->create(['starts_at' => now()->addHour()]);
        $this->ticketType = TicketType::factory()->for($this->event)->create(['name' => 'General']);
    }

    public function test_the_dashboard_counts_check_ins_by_type_and_gate(): void
    {
        $gate = $this->event->gates()->create(['name' => 'North']);
        $admitted = $this->ticket(TicketStatus::Used);
        $this->ticket(TicketStatus::Valid);
        $this->ticket(TicketStatus::Void);
        $this->log($admitted, ScanResult::Valid, $gate->id);
        $this->log($admitted, ScanResult::AlreadyUsed, $gate->id);
        $this->log(null, ScanResult::Invalid);

        $this->actingAs($this->member(OrganizationRole::Scanner))
            ->get(route('organizer.check-in.show', $this->event->ulid))
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('organizer/check-in/show')
                ->where('stats.tickets_total', 2)
                ->where('stats.checked_in', 1)
                ->where('stats.duplicates', 1)
                ->where('stats.invalid', 1)
                ->where('stats.by_type', [['name' => 'General', 'total' => 2, 'checked_in' => 1]])
                ->where('stats.by_gate', [['name' => 'North', 'count' => 1]])
                ->has('stats.rate', 1)
                ->where('canManage', false));
    }

    public function test_gates_and_scanner_links_are_hidden_when_switched_off(): void
    {
        config(['features.gates' => false, 'features.device_scanner' => false]);
        $this->event->gates()->create(['name' => 'North']);
        $this->actingAs($this->member(OrganizationRole::Manager));

        $this->get(route('organizer.check-in.index'))->assertInertia(fn (Assert $page) => $page->where('scanUrl', null)->where('devices', null));
        $this->get(route('organizer.check-in.show', $this->event->ulid))
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page->where('gates', null)->where('scanUrl', null));
        $this->post(route('organizer.check-in.gates.store', $this->event->ulid), ['name' => 'VIP'])->assertNotFound();
        $this->get(route('scan'))->assertNotFound();
    }

    public function test_another_organizations_event_is_not_found(): void
    {
        $other = Event::factory()->published()->create();

        $this->actingAs($this->member(OrganizationRole::Manager))->get(route('organizer.check-in.show', $other->ulid))->assertNotFound();
    }

    public function test_a_manager_adds_a_gate_limited_to_ticket_types(): void
    {
        $this->actingAs($this->member(OrganizationRole::Manager))
            ->post(route('organizer.check-in.gates.store', $this->event->ulid), ['name' => 'VIP', 'ticket_type_ids' => [$this->ticketType->id]])
            ->assertSessionHasNoErrors();

        $gate = $this->event->gates()->sole();
        $this->assertSame('VIP', $gate->name);
        $this->assertSame([$this->ticketType->id], $gate->ticket_type_ids);
    }

    public function test_a_gate_cannot_use_another_events_ticket_type(): void
    {
        $foreignType = TicketType::factory()->create();

        $this->actingAs($this->member(OrganizationRole::Manager))
            ->post(route('organizer.check-in.gates.store', $this->event->ulid), ['name' => 'VIP', 'ticket_type_ids' => [$foreignType->id]])
            ->assertSessionHasErrors('ticket_type_ids.0');
    }

    public function test_a_scanner_cannot_change_gates_or_revoke_devices(): void
    {
        $scanner = $this->member(OrganizationRole::Scanner);
        $device = $this->organization->scannerDevices()->create(['name' => 'Gate phone']);

        $this->actingAs($scanner)->post(route('organizer.check-in.gates.store', $this->event->ulid), ['name' => 'VIP'])->assertForbidden();
        $this->actingAs($scanner)->delete(route('organizer.scanner-devices.revoke', $device->ulid))->assertForbidden();
    }

    public function test_a_gate_of_another_event_cannot_be_removed_through_this_event(): void
    {
        $foreignGate = Event::factory()->for($this->organization)->create()->gates()->create(['name' => 'Elsewhere']);

        $this->actingAs($this->member(OrganizationRole::Manager))
            ->delete(route('organizer.check-in.gates.destroy', [$this->event->ulid, $foreignGate->id]))
            ->assertNotFound();
    }

    #[DataProvider('channelMembers')]
    public function test_only_the_organizations_team_may_listen_to_live_check_ins(?OrganizationRole $role, int $status): void
    {
        config([
            'broadcasting.default' => 'reverb',
            'broadcasting.connections.reverb.key' => 'test-key',
            'broadcasting.connections.reverb.secret' => 'test-secret',
            'broadcasting.connections.reverb.app_id' => 'test-app',
        ]);
        // Channels register on the broadcaster that was active at boot; register them on Reverb's.
        Broadcast::forgetDrivers();
        require base_path('routes/channels.php');
        $user = $role ? $this->member($role) : User::factory()->create();

        $this->actingAs($user)
            ->post('/broadcasting/auth', ['socket_id' => '1234.5678', 'channel_name' => "private-organizer.event.{$this->event->ulid}"])
            ->assertStatus($status);
    }

    /**
     * @return array<string, array{?OrganizationRole, int}>
     */
    public static function channelMembers(): array
    {
        return [
            'gate staff' => [OrganizationRole::Scanner, 200],
            'manager' => [OrganizationRole::Manager, 200],
            'outsider' => [null, 403],
        ];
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

    private function ticket(TicketStatus $status): Ticket
    {
        return Ticket::factory()->for($this->event)->for($this->ticketType)->create(['status' => $status]);
    }

    private function log(?Ticket $ticket, ScanResult $result, ?int $gateId = null): void
    {
        ScanLog::create([
            'ulid' => strtolower((string) Str::ulid()),
            'event_id' => $this->event->id,
            'ticket_id' => $ticket?->id,
            'gate_id' => $gateId,
            'scanned_code' => 'code',
            'result' => $result,
            'scanned_at' => now(),
        ]);
    }
}
