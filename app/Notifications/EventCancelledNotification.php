<?php

namespace App\Notifications;

use App\Models\Order;
use App\Support\Money;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

/**
 * Tells a buyer their event is off, what they get back and from whom.
 */
class EventCancelledNotification extends Notification implements ShouldQueue
{
    use Queueable;

    public function __construct(public Order $order) {}

    /**
     * @return array<int, string>
     */
    public function via(object $notifiable): array
    {
        return ['mail'];
    }

    public function toMail(object $notifiable): MailMessage
    {
        $order = $this->order->loadMissing(['event.organization', 'refunds']);
        $event = $order->event;
        $organizer = $event->organization;
        $refund = $order->ticketPriceToRefund();

        $mail = (new MailMessage)
            ->subject(__('Event cancelled: :event', ['event' => $event->title]))
            ->line(__(':event on :date has been cancelled by :organizer.', [
                'event' => $event->title,
                'date' => $event->starts_at->timezone(config('brand.display_timezone'))->translatedFormat('j M Y, g:i a'),
                'organizer' => $organizer->name,
            ]))
            ->line(__('Reason: :reason', ['reason' => $event->cancellation_reason]))
            ->line(__('Your tickets for order :reference no longer work.', ['reference' => $order->reference]));

        if ($refund > 0) {
            $mail->line(__(':organizer will refund your ticket price: :amount.', ['organizer' => $organizer->name, 'amount' => Money::format($refund)]));

            if ($order->total > $order->subtotal - $order->discount) {
                $mail->line(__('The service charge and payment fee you paid are not refunded.'));
            }
        }

        $contact = collect([$organizer->email, $organizer->phone])->filter()->implode(', ');

        if ($contact !== '') {
            $mail->line(__('Questions about this? Contact :organizer: :contact', ['organizer' => $organizer->name, 'contact' => $contact]));
        }

        return $mail->action(__('See the event'), route('events.show', $event));
    }
}
