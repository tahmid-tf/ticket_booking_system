<?php

namespace Tests\Feature\Tickets;

use App\Enums\MessageStatus;
use App\Mail\TicketsMail;
use App\Models\EmailLog;
use App\Models\Event;
use App\Models\SmsLog;
use App\Support\Sms\SmsManager;
use App\Support\Tickets\TicketDelivery;
use App\Support\Tickets\TicketLinks;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Mail;
use Tests\Feature\Checkout\BuildsCheckouts;
use Tests\TestCase;

class TicketDeliveryTest extends TestCase
{
    use BuildsCheckouts, IssuesTickets, RefreshDatabase;

    public function test_paying_sends_tickets_by_email_with_pdf_and_by_sms(): void
    {
        Mail::fake();
        $order = $this->buyThroughSandbox($this->onSaleEvent(), 2);

        Mail::assertSent(TicketsMail::class, function (TicketsMail $mail) use ($order) {
            return $mail->hasTo('rahim@example.com')
                && $mail->tickets->count() === 2
                && $mail->viewUrl === TicketLinks::order($order)
                && $mail->attachments()[0]->as === 'tickets-'.strtolower($order->reference).'.pdf';
        });
        $this->assertSame(MessageStatus::Sent, EmailLog::sole()->status);

        $sms = SmsLog::where('to', '+8801712345678')->latest('id')->firstOrFail();
        $this->assertStringContainsString('2 tickets', $sms->message);
        $this->assertStringContainsString(TicketLinks::order($order), $sms->message);
    }

    public function test_ticket_email_renders_with_a_pdf_attachment(): void
    {
        $order = $this->paidOrder(2, ['rotating_qr' => false]);
        $mail = new TicketsMail($order->event, $order->tickets()->get(), $order->reference, TicketLinks::order($order));

        $mail->assertSeeInHtml($order->event->title);
        $mail->assertSeeInHtml($order->tickets()->first()->short_code);
        $this->assertStringStartsWith('%PDF', $mail->attachments()[0]->attachWith(fn ($path) => '', fn ($data) => $data()));
    }

    public function test_tickets_say_when_the_event_ends(): void
    {
        $event = new Event(['starts_at' => '2027-01-10 13:00:00', 'ends_at' => '2027-01-10 17:00:00']);

        $this->assertSame('Sun, 10 Jan 2027 · 7:00 PM – 11:00 PM', $event->dateRange('D, j M Y'));

        // 19:00 UTC is already the next day in Bangladesh.
        $event->ends_at = '2027-01-10 19:00:00';
        $this->assertSame('Sun, 10 Jan 2027 · 7:00 PM – Mon, 11 Jan 2027 · 1:00 AM', $event->dateRange('D, j M Y'));

        $event->ends_at = null;
        $this->assertSame('Sun, 10 Jan 2027 · 7:00 PM', $event->dateRange('D, j M Y'));
    }

    public function test_failed_sms_is_logged_and_retried(): void
    {
        config(['services.sms.driver' => 'http', 'services.sms.url' => 'https://sms.test/send']);
        Http::fake(['sms.test/*' => Http::response('down', 500)]);
        $order = $this->paidOrder();

        try {
            app(TicketDelivery::class)->smsOrder($order);
            $this->fail('A failed SMS must throw so the job retries.');
        } catch (\RuntimeException) {
        }

        $this->assertSame(MessageStatus::Failed, SmsLog::sole()->status);
    }

    public function test_http_sms_driver_sends_the_configured_parameters(): void
    {
        config(['services.sms' => [
            'driver' => 'http', 'url' => 'https://sms.test/api', 'key' => 'secret', 'sender_id' => 'BRAND', 'method' => 'post',
            'params' => ['key' => 'api_key', 'sender' => 'senderid', 'to' => 'number', 'message' => 'message'],
            'number_format' => '880', 'success_field' => 'response_code', 'success_value' => '202', 'message_id_field' => 'message_id',
        ]]);
        Http::fake(['sms.test/*' => Http::response(['response_code' => 202, 'message_id' => 'M-1'])]);

        $log = app(SmsManager::class)->sendMessage('+8801712345678', 'Hello');

        $this->assertSame(MessageStatus::Sent, $log->status);
        $this->assertSame('M-1', $log->provider_message_id);
        Http::assertSent(fn ($request) => $request['api_key'] === 'secret' && $request['number'] === '8801712345678' && $request['senderid'] === 'BRAND' && $request['message'] === 'Hello');
    }

    public function test_http_sms_driver_treats_an_unexpected_response_code_as_failure(): void
    {
        config(['services.sms.driver' => 'http', 'services.sms.url' => 'https://sms.test/api', 'services.sms.success_field' => 'response_code', 'services.sms.success_value' => '202']);
        Http::fake(['sms.test/*' => Http::response(['response_code' => 1007, 'error_message' => 'Balance insufficient'])]);

        $log = app(SmsManager::class)->sendMessage('+8801712345678', 'Hello');

        $this->assertSame(MessageStatus::Failed, $log->status);
        $this->assertStringContainsString('Balance insufficient', $log->error);
    }

    public function test_brevo_webhook_records_bounces(): void
    {
        config(['services.brevo.webhook_secret' => 'brevo-secret']);
        $log = EmailLog::create(['to' => 'a@example.com', 'subject' => 'Tickets', 'provider_message_id' => 'abc@smtp-relay.brevo.com', 'status' => MessageStatus::Sent]);

        $this->postJson(route('webhooks.brevo', ['token' => 'wrong']), ['event' => 'hard_bounce', 'message-id' => '<abc@smtp-relay.brevo.com>'])->assertUnauthorized();
        $this->assertSame(MessageStatus::Sent, $log->fresh()->status);

        $this->postJson(route('webhooks.brevo', ['token' => 'brevo-secret']), ['event' => 'hard_bounce', 'message-id' => '<abc@smtp-relay.brevo.com>', 'reason' => 'mailbox does not exist'])->assertOk();

        $this->assertSame(MessageStatus::Bounced, $log->fresh()->status);
        $this->assertSame('mailbox does not exist', $log->fresh()->error);
    }
}
