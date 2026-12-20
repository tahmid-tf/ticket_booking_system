<?php

namespace App\Support\Tickets;

use App\Enums\MessageStatus;
use App\Enums\TicketStatus;
use App\Mail\TicketsMail;
use App\Models\EmailLog;
use App\Models\Order;
use App\Models\Ticket;
use App\Support\Sms\SmsManager;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Traits\Localizable;
use RuntimeException;
use Throwable;

/**
 * Sends tickets to a person by email (with PDF) and SMS (with link). Every
 * attempt is logged; a failed attempt throws so the queued job retries.
 */
class TicketDelivery
{
    use Localizable;

    public function __construct(private SmsManager $sms) {}

    /**
     * The buyer's live tickets from this order (transferred ones went to someone else).
     *
     * @return Collection<int, Ticket>
     */
    public function buyerTickets(Order $order): Collection
    {
        return $order->tickets()
            ->where('status', TicketStatus::Valid)
            ->where('holder_phone', $order->buyer_phone)
            ->with(['event.venue', 'event.city', 'event.gates', 'ticketType', 'seat', 'order'])
            ->orderBy('id')
            ->get();
    }

    public function emailOrder(Order $order): void
    {
        $tickets = $this->buyerTickets($order);

        if ($order->buyer_email === null || $tickets->isEmpty()) {
            return;
        }

        $this->withLocale($order->locale, fn () => $this->sendMail(
            $order->buyer_email,
            new TicketsMail($order->event, $tickets, $order->reference, TicketLinks::order($order)),
            $order,
        ));
    }

    public function smsOrder(Order $order): void
    {
        $tickets = $this->buyerTickets($order);

        if ($order->buyer_phone === null || $tickets->isEmpty()) {
            return;
        }

        $message = $this->withLocale($order->locale, fn () => $this->smsText($order, $tickets->count(), $tickets->count() === 1 && ! $order->event->rotating_qr ? $tickets->first()->short_code : null, TicketLinks::order($order)));

        $this->sendSms($order->buyer_phone, $message, $order);
    }

    /**
     * A single ticket to its holder: after a transfer, or when resending.
     */
    public function emailTicket(Ticket $ticket, ?string $transferredFrom = null): void
    {
        if ($ticket->holder_email === null) {
            return;
        }

        $ticket->loadMissing(['event.venue', 'event.city', 'event.gates', 'ticketType', 'seat', 'order']);

        $this->withLocale($ticket->order->locale, fn () => $this->sendMail(
            $ticket->holder_email,
            new TicketsMail($ticket->event, collect([$ticket]), $ticket->order->reference, TicketLinks::ticket($ticket), $transferredFrom),
            $ticket,
        ));
    }

    public function smsTicket(Ticket $ticket, ?string $transferredFrom = null): void
    {
        if ($ticket->holder_phone === null) {
            return;
        }

        $ticket->loadMissing(['event', 'order']);
        $message = $this->withLocale($ticket->order->locale, fn () => $transferredFrom
            ? __(':brand: :name sent you a ticket for :event, :date. View: :link', [
                'brand' => config('brand.name'),
                'name' => $transferredFrom,
                'event' => $ticket->event->title,
                'date' => $ticket->event->starts_at->timezone(config('brand.display_timezone'))->format('j M, g:i A'),
                'link' => TicketLinks::ticket($ticket),
            ])
            : $this->smsText($ticket->order, 1, $ticket->event->rotating_qr ? null : $ticket->short_code, TicketLinks::ticket($ticket)));

        $this->sendSms($ticket->holder_phone, $message, $ticket);
    }

    private function smsText(Order $order, int $count, ?string $code, string $link): string
    {
        $event = $order->event;

        return trim(trans_choice(':brand: :count ticket for :event, :date.|:brand: :count tickets for :event, :date.', $count, [
            'brand' => config('brand.name'),
            'count' => $count,
            'event' => $event->title,
            'date' => $event->starts_at->timezone(config('brand.display_timezone'))->format('j M, g:i A'),
        ]).' '.($code ? __('Code :code.', ['code' => $code]).' ' : '').__('View: :link', ['link' => $link]));
    }

    /**
     * Save the provider message ID for delivery updates. Log failures and rethrow them so
     * the delivery job can retry.
     */
    private function sendMail(string $to, TicketsMail $mail, Order|Ticket $related): void
    {
        $log = EmailLog::create([
            'related_type' => $related->getMorphClass(),
            'related_id' => $related->getKey(),
            'to' => $to,
            'subject' => $mail->envelope()->subject,
            'mailable' => TicketsMail::class,
            'status' => MessageStatus::Queued,
        ]);

        try {
            $sent = Mail::to($to)->send($mail);
            $log->update(['status' => MessageStatus::Sent, 'provider_message_id' => self::messageId($sent?->getMessageId())]);
        } catch (Throwable $exception) {
            $log->update(['status' => MessageStatus::Failed, 'error' => mb_substr($exception->getMessage(), 0, 1000)]);

            throw $exception;
        }
    }

    private function sendSms(string $to, string $message, Order|Ticket $related): void
    {
        $log = $this->sms->sendMessage($to, $message, $related);

        if ($log->status === MessageStatus::Failed) {
            throw new RuntimeException("SMS to {$to} failed: {$log->error}");
        }
    }

    /**
     * Remove the optional angle brackets so outgoing mail and delivery webhooks use the
     * same message ID.
     */
    public static function messageId(?string $id): ?string
    {
        return $id === null ? null : trim($id, '<> ');
    }
}
