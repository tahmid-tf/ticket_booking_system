<?php

namespace Tests\Feature\Security;

use App\Enums\PaymentGateway;
use App\Models\Event;
use App\Models\Order;
use App\Models\Organization;
use App\Models\Ticket;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

class EncryptedColumnsTest extends TestCase
{
    use RefreshDatabase;

    public function test_event_signing_keys_are_stored_encrypted_and_tickets_still_verify(): void
    {
        $ticket = Ticket::factory()->create();
        $event = $ticket->event;

        $stored = DB::table('events')->where('id', $event->id)->value('ticket_secret');

        $this->assertNotSame($event->ticket_secret, $stored);
        $this->assertStringNotContainsString($event->ticket_secret, base64_decode($stored));
        $this->assertSame(64, strlen(Event::find($event->id)->ticket_secret));
        $this->assertTrue($ticket->fresh()->hasValidSignature(Event::find($event->id)->ticket_secret));
    }

    public function test_organizer_tax_numbers_are_stored_encrypted(): void
    {
        $organization = Organization::factory()->create(['tin' => '123456789012', 'bin' => '000123456-0101', 'trade_licence' => 'TRAD/DNCC/123456/2026']);

        $row = DB::table('organizations')->where('id', $organization->id)->first(['tin', 'bin', 'trade_licence']);

        foreach (['tin', 'bin', 'trade_licence'] as $column) {
            $this->assertNotSame($organization->{$column}, $row->{$column});
        }
        $this->assertSame('123456789012', $organization->fresh()->tin);
    }

    public function test_gateway_payloads_are_stored_encrypted(): void
    {
        $payment = Order::factory()->create()->payments()->create([
            'gateway' => PaymentGateway::Bkash,
            'amount' => 109_550,
            'payload' => ['trxID' => 'BKASH123', 'customerMsisdn' => '01711000000'],
        ]);

        $this->assertStringNotContainsString('01711000000', DB::table('payments')->where('id', $payment->id)->value('payload'));
        $this->assertSame('BKASH123', $payment->fresh()->payload['trxID']);
    }
}
