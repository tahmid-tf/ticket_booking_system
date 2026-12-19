<?php

namespace Tests\Feature\BackOffice;

use App\Enums\LedgerEntryType;
use App\Enums\MessageStatus;
use App\Enums\OrganizationRole;
use App\Enums\TicketStatus;
use App\Mail\AttendeeMessageMail;
use App\Models\Addon;
use App\Models\AttendeeAnswer;
use App\Models\AttendeeMessage;
use App\Models\Event;
use App\Models\LedgerEntry;
use App\Models\Order;
use App\Models\Organization;
use App\Models\Plan;
use App\Models\PlatformSetting;
use App\Models\Settlement;
use App\Models\SmsLog;
use App\Models\Subscription;
use App\Models\TaxRule;
use App\Models\Ticket;
use App\Models\TicketType;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Mail;
use Inertia\Testing\AssertableInertia as Assert;
use OpenSpout\Reader\XLSX\Reader;
use Tests\TestCase;

class AttendeesTest extends TestCase
{
    use RefreshDatabase;

    private Organization $organization;

    private Event $event;

    private User $organizer;

    protected function setUp(): void
    {
        parent::setUp();

        $this->organization = Organization::factory()->onboarded()->verified()->create();
        $this->event = Event::factory()->published()->for($this->organization)->create(['title' => 'Jazz Night']);
        $this->organizer = User::factory()->create();
        $this->organization->members()->attach($this->organizer, ['role' => OrganizationRole::Owner]);

        Addon::create(['slug' => 'sms', 'name' => 'SMS', 'pricing' => 'per_unit', 'price' => 50, 'unit_label' => 'message', 'is_active' => true]);
        TaxRule::create(['code' => 'vat', 'name' => 'VAT', 'rate_bps' => 1_500, 'effective_from' => now()->subYear()]);
    }

    public function test_the_attendee_list_searches_by_name(): void
    {
        $this->ticket(['holder_name' => 'Nusrat Jahan']);
        $this->ticket(['holder_name' => 'Karim Ahmed']);

        $this->actingAs($this->organizer)
            ->get(route('organizer.attendees.index', ['event' => $this->event->ulid, 'search' => 'nusrat']))
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page->has('tickets.data', 1)->where('tickets.data.0.holder', 'Nusrat Jahan'));
    }

    public function test_the_list_shows_who_is_checked_in_and_who_is_not(): void
    {
        $this->ticket(['holder_name' => 'Inside', 'status' => TicketStatus::Used, 'checked_in_at' => now()]);
        $this->ticket(['holder_name' => 'Waiting']);
        $this->ticket(['holder_name' => 'Waiting too']);
        $this->ticket(['holder_name' => 'Refunded', 'status' => TicketStatus::Void]);

        $this->actingAs($this->organizer)
            ->get(route('organizer.attendees.index', ['status' => 'valid']))
            ->assertInertia(fn (Assert $page) => $page
                ->where('checkIns', ['checked_in' => 1, 'not_checked_in' => 2])
                ->has('tickets.data', 2)
                ->where('tickets.data.0.holder', 'Waiting'));

        $this->get(route('organizer.attendees.index', ['status' => 'used']))
            ->assertInertia(fn (Assert $page) => $page->has('tickets.data', 1)->where('tickets.data.0.holder', 'Inside'));
    }

    public function test_the_csv_export_includes_answers_and_neutralises_formulas(): void
    {
        $ticket = $this->ticket(['holder_name' => '=HYPERLINK("http://evil")']);
        $question = $this->event->questions()->create(['label' => 'T-shirt size', 'type' => 'text', 'is_required' => false, 'per_attendee' => true, 'sort_order' => 0]);
        AttendeeAnswer::create(['order_id' => $ticket->order_id, 'ticket_id' => $ticket->id, 'event_question_id' => $question->id, 'answer' => 'XL']);

        $csv = $this->actingAs($this->organizer)->get(route('organizer.attendees.export', $this->event->ulid))->assertOk()->streamedContent();

        $this->assertStringContainsString('T-shirt size', $csv);
        $this->assertStringContainsString('XL', $csv);
        $this->assertStringContainsString("'=HYPERLINK", $csv);
    }

    public function test_the_excel_export_follows_the_filter_and_keeps_every_cell_as_text(): void
    {
        $this->ticket(['holder_name' => '=HYPERLINK("http://evil")', 'holder_phone' => '+8801711111111']);
        $this->ticket(['holder_name' => 'Inside', 'status' => TicketStatus::Used, 'checked_in_at' => now()]);

        $content = $this->actingAs($this->organizer)
            ->get(route('organizer.attendees.export-excel', ['event' => $this->event->ulid, 'status' => 'valid']))
            ->assertOk()
            ->assertDownload()
            ->streamedContent();

        $path = tempnam(sys_get_temp_dir(), 'attendees');
        file_put_contents($path, $content);
        $reader = new Reader;
        $reader->open($path);
        $rows = [];
        foreach ($reader->getSheetIterator() as $sheet) {
            foreach ($sheet->getRowIterator() as $row) {
                $rows[] = $row;
            }
        }
        $reader->close();
        $sheetXml = file_get_contents('zip://'.$path.'#xl/worksheets/sheet1.xml');
        unlink($path);

        $this->assertCount(2, $rows);
        $this->assertStringContainsString('HYPERLINK', $sheetXml);
        $this->assertStringNotContainsString('<f>', $sheetXml);
        $this->assertSame('=HYPERLINK("http://evil")', $rows[1]->toArray()[0]);
        $this->assertSame('+8801711111111', $rows[1]->toArray()[1]);
        $this->assertSame('Not checked in', $rows[1]->toArray()[7]);
    }

    public function test_gate_staff_cannot_export_attendees(): void
    {
        $scanner = User::factory()->create();
        $this->organization->members()->attach($scanner, ['role' => OrganizationRole::Scanner]);

        $this->actingAs($scanner)->get(route('organizer.attendees.export', $this->event->ulid))->assertForbidden();
        $this->get(route('organizer.attendees.export-excel', $this->event->ulid))->assertForbidden();
    }

    public function test_an_sms_quote_counts_unique_phones_parts_allowance_and_vat(): void
    {
        $this->givePlanSmsAllowance(1);
        $this->ticket(['holder_phone' => '+8801711111111']);
        $this->ticket(['holder_phone' => '+8801711111111']);
        $this->ticket(['holder_phone' => '+8801722222222']);
        $this->ticket(['holder_phone' => '+8801733333333', 'status' => TicketStatus::Void]);

        $this->actingAs($this->organizer)
            ->postJson(route('organizer.attendees.quote', $this->event->ulid), ['channel' => 'sms', 'audience' => 'all', 'body' => str_repeat('a', 161)])
            ->assertOk()
            ->assertJson(['recipients' => 2, 'segments' => 2, 'messages' => 4, 'free_messages' => 1, 'cost' => 150, 'vat' => 23, 'total' => 173]);
    }

    public function test_an_sms_costs_only_its_price_while_vat_is_off(): void
    {
        PlatformSetting::put(PlatformSetting::VAT_ENABLED, false);
        $this->ticket(['holder_phone' => '+8801711111111']);
        $this->ticket(['holder_phone' => '+8801722222222']);
        $this->settledMoney(100_000);
        $sms = ['channel' => 'sms', 'audience' => 'all', 'body' => 'Gates open at 6pm'];

        $this->actingAs($this->organizer)
            ->postJson(route('organizer.attendees.quote', $this->event->ulid), $sms)
            ->assertJson(['cost' => 100, 'vat' => 0, 'total' => 100]);
        $this->post(route('organizer.attendees.message', $this->event->ulid), $sms)->assertSessionHasNoErrors();

        $this->assertSame(-100, LedgerEntry::where('type', LedgerEntryType::Addon)->sole()->amount);
        $this->assertFalse(LedgerEntry::where('type', LedgerEntryType::Vat)->exists());
    }

    public function test_sending_an_sms_charges_the_balance_and_texts_each_holder(): void
    {
        $this->ticket(['holder_phone' => '+8801711111111']);
        $this->ticket(['holder_phone' => '+8801722222222']);
        $this->settledMoney(100_000);

        $this->actingAs($this->organizer)
            ->post(route('organizer.attendees.message', $this->event->ulid), ['channel' => 'sms', 'audience' => 'all', 'body' => 'Gates open at 6pm'])
            ->assertSessionHasNoErrors();

        $this->assertSame(-100, LedgerEntry::where('type', LedgerEntryType::Addon)->sole()->amount);
        $this->assertSame(-15, LedgerEntry::where('type', LedgerEntryType::Vat)->sole()->amount);
        $this->assertSame(2, SmsLog::where('message', 'Gates open at 6pm')->count());
        $this->assertSame(MessageStatus::Sent, AttendeeMessage::sole()->status);
        $this->assertSame(2, AttendeeMessage::sole()->sent);
    }

    public function test_an_sms_the_balance_cannot_cover_is_refused(): void
    {
        $this->ticket(['holder_phone' => '+8801711111111']);

        $this->actingAs($this->organizer)
            ->post(route('organizer.attendees.message', $this->event->ulid), ['channel' => 'sms', 'audience' => 'all', 'body' => 'Hello'])
            ->assertSessionHasErrors('body');

        $this->assertSame(0, AttendeeMessage::count());
        $this->assertSame(0, SmsLog::count());
    }

    public function test_an_email_goes_only_to_people_not_checked_in_when_asked(): void
    {
        Mail::fake();
        $this->ticket(['holder_email' => 'waiting@example.com']);
        $this->ticket(['holder_email' => 'inside@example.com', 'status' => TicketStatus::Used]);

        $this->actingAs($this->organizer)
            ->post(route('organizer.attendees.message', $this->event->ulid), ['channel' => 'email', 'audience' => 'not_checked_in', 'subject' => 'Parking', 'body' => 'Use gate B'])
            ->assertSessionHasNoErrors();

        Mail::assertSent(AttendeeMessageMail::class, fn (AttendeeMessageMail $mail) => $mail->hasTo('waiting@example.com'));
        Mail::assertSent(AttendeeMessageMail::class, 1);
        $this->assertSame(0, LedgerEntry::count());
    }

    public function test_finance_cannot_message_attendees(): void
    {
        $finance = User::factory()->create();
        $this->organization->members()->attach($finance, ['role' => OrganizationRole::Finance]);

        $this->actingAs($finance)
            ->post(route('organizer.attendees.message', $this->event->ulid), ['channel' => 'email', 'audience' => 'all', 'subject' => 'Hi', 'body' => 'Hi'])
            ->assertForbidden();
    }

    /**
     * @param  array<string, mixed>  $attributes
     */
    private function ticket(array $attributes = []): Ticket
    {
        $type = TicketType::firstOrCreate(['event_id' => $this->event->id], TicketType::factory()->raw(['event_id' => $this->event->id]));
        $order = Order::factory()->for($this->event)->create(['organization_id' => $this->organization->id]);

        return Ticket::factory()->for($this->event)->for($type)->create(['order_id' => $order->id, 'status' => TicketStatus::Valid, ...$attributes]);
    }

    private function givePlanSmsAllowance(int $messages): void
    {
        $plan = Plan::factory()->create(['features' => ['sms_included' => $messages]]);
        Subscription::factory()->for($this->organization)->for($plan)->create(['current_period_start' => now()->addMinute()]);
    }

    /**
     * Money from a settled event, so it is available to spend.
     */
    private function settledMoney(int $amount): void
    {
        LedgerEntry::record($this->organization, LedgerEntryType::Sale, $amount, ['event_id' => $this->event->id]);
        $last = LedgerEntry::latest('id')->first();
        Settlement::create(['organization_id' => $this->organization->id, 'event_id' => $this->event->id, 'last_ledger_entry_id' => $last->id, 'period_start' => now(), 'period_end' => now(), 'gross' => $amount, 'platform_fee' => 0, 'gateway_fee' => 0, 'vat' => 0, 'addons' => 0, 'refunds' => 0, 'net' => $amount]);
    }
}
