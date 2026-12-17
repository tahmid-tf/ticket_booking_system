<?php

namespace Tests\Feature\Scanning;

use App\Enums\TicketStatus;
use App\Models\ScanLog;
use App\Models\ScannerDevice;
use App\Models\Ticket;
use App\Support\Tickets\RotatingCode;
use App\Support\Tickets\TicketLinks;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Str;
use Illuminate\Testing\TestResponse;
use Inertia\Testing\AssertableInertia as Assert;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\Feature\Tickets\IssuesTickets;
use Tests\TestCase;

class RotatingCodeTest extends TestCase
{
    use IssuesTickets, RefreshDatabase;

    private Ticket $ticket;

    private string $token;

    protected function setUp(): void
    {
        parent::setUp();
        Mail::fake();

        $this->ticket = $this->paidOrder(eventAttributes: ['rotating_qr' => true])->tickets()->sole();
        $device = ScannerDevice::create(['organization_id' => $this->ticket->event->organization_id, 'name' => 'Gate phone']);
        $this->token = $device->createToken('scanner', ['scan'])->plainTextToken;
    }

    public function test_a_current_rotating_code_lets_the_holder_in(): void
    {
        $this->sync(RotatingCode::payload($this->ticket, now()))->assertJsonPath('results.0.result', 'valid');

        $this->assertSame(TicketStatus::Used, $this->ticket->fresh()->status);
    }

    public function test_a_live_code_still_works_after_the_event_switches_to_printable_codes(): void
    {
        $liveCode = RotatingCode::payload($this->ticket, now()->subMinutes(5));
        $this->ticket->event->update(['rotating_qr' => false]);

        $this->sync($liveCode)->assertJsonPath('results.0.result', 'valid');
    }

    public function test_a_code_from_a_minute_ago_still_works_for_clock_drift(): void
    {
        $this->sync(RotatingCode::payload($this->ticket, now()->subSeconds(60)))->assertJsonPath('results.0.result', 'valid');
    }

    /**
     * @return array<string, array{string}>
     */
    public static function staleCodes(): array
    {
        return [
            'a screenshot from five minutes ago' => ['rotating'],
            'the static QR code' => ['static'],
            'the printed barcode' => ['barcode'],
        ];
    }

    #[DataProvider('staleCodes')]
    public function test_stale_or_static_codes_are_refused_as_expired(string $kind): void
    {
        $code = match ($kind) {
            'rotating' => RotatingCode::payload($this->ticket, now()->subMinutes(5)),
            'static' => $this->ticket->qrPayload(),
            'barcode' => $this->ticket->short_code,
        };

        $this->sync($code)->assertJsonPath('results.0.result', 'expired');

        $this->assertSame(TicketStatus::Valid, $this->ticket->fresh()->status);
        $this->assertSame($this->ticket->id, ScanLog::sole()->ticket_id);
    }

    public function test_an_offline_scan_is_judged_by_when_it_was_scanned_not_when_it_synced(): void
    {
        $scannedAt = now()->subMinutes(20);

        $this->sync(RotatingCode::payload($this->ticket, $scannedAt), $scannedAt->toIso8601String())->assertJsonPath('results.0.result', 'valid');
    }

    public function test_a_forged_rotating_code_is_invalid(): void
    {
        $step = RotatingCode::step(now());

        $this->sync("T2.{$this->ticket->ulid}.{$step}.0123456789abcdef")->assertJsonPath('results.0.result', 'invalid');

        $this->assertNull(ScanLog::sole()->ticket_id);
    }

    public function test_the_holder_gets_only_the_tickets_own_key_and_no_fixed_codes(): void
    {
        $this->get(TicketLinks::ticket($this->ticket))->assertInertia(fn (Assert $page) => $page
            ->where('tickets.0.code', null)
            ->where('tickets.0.short_code', null)
            ->where('tickets.0.rotation_key', RotatingCode::key($this->ticket->ulid, $this->ticket->event->ticket_secret))
            ->where('tickets.0.links.apple', null)
            ->where('tickets.0.links.google', null));

        $this->assertNotSame($this->ticket->event->ticket_secret, RotatingCode::key($this->ticket->ulid, $this->ticket->event->ticket_secret));
    }

    public function test_the_manifest_tells_scanners_the_event_uses_live_codes(): void
    {
        $this->withToken($this->token)->getJson(route('api.scanner.manifest', $this->ticket->event->ulid))
            ->assertJsonPath('event.rotating_qr', true)
            ->assertJsonPath('event.requires_id_check', false);
    }

    private function sync(string $code, ?string $scannedAt = null): TestResponse
    {
        return $this->withToken($this->token)->postJson(route('api.scanner.sync', $this->ticket->event->ulid), ['scans' => [[
            'ulid' => strtolower((string) Str::ulid()),
            'code' => $code,
            'scanned_at' => $scannedAt ?? now()->toIso8601String(),
            'offline' => $scannedAt !== null,
        ]]]);
    }
}
