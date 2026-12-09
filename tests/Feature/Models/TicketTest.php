<?php

namespace Tests\Feature\Models;

use App\Enums\TicketStatus;
use App\Models\Seat;
use App\Models\SeatMap;
use App\Models\Ticket;
use App\Models\Venue;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class TicketTest extends TestCase
{
    use RefreshDatabase;

    public function test_new_ticket_gets_a_unique_twelve_digit_short_code(): void
    {
        $ticket = Ticket::factory()->create();

        $this->assertMatchesRegularExpression('/^\d{12}$/', $ticket->short_code);
    }

    public function test_qr_payload_carries_ulid_and_a_signature_valid_for_the_event_secret(): void
    {
        $ticket = Ticket::factory()->create();

        $this->assertSame("T1.{$ticket->ulid}.{$ticket->signature}", $ticket->qrPayload());
        $this->assertTrue($ticket->hasValidSignature($ticket->event->ticket_secret));
        $this->assertFalse($ticket->hasValidSignature('another-event-secret'));
    }

    public function test_tampered_signature_is_rejected(): void
    {
        $ticket = Ticket::factory()->create();
        $ticket->signature = str_repeat('0', 16);

        $this->assertFalse($ticket->hasValidSignature($ticket->event->ticket_secret));
    }

    public function test_a_seat_cannot_hold_two_live_tickets_for_the_same_event(): void
    {
        $first = Ticket::factory()->create(['seat_id' => $this->seat()->id]);

        $this->expectException(UniqueConstraintViolationException::class);

        Ticket::factory()->create([
            'order_item_id' => $first->order_item_id,
            'seat_id' => $first->seat_id,
        ]);
    }

    public function test_a_voided_ticket_frees_its_seat_for_reissue(): void
    {
        $first = Ticket::factory()->create(['seat_id' => $this->seat()->id]);
        $first->update(['status' => TicketStatus::Void]);

        $reissued = Ticket::factory()->create([
            'order_item_id' => $first->order_item_id,
            'seat_id' => $first->seat_id,
        ]);

        $this->assertModelExists($reissued);
    }

    private function seat(): Seat
    {
        $seatMap = SeatMap::create(['venue_id' => Venue::factory()->create()->id, 'name' => 'Hall', 'layout' => []]);
        $section = $seatMap->sections()->create(['name' => 'A', 'price_zone' => 'standard']);

        return $section->seats()->create(['seat_map_id' => $seatMap->id, 'row' => 'A', 'number' => 1, 'label' => 'A1', 'x' => 0, 'y' => 0, 'price_zone' => 'standard']);
    }
}
