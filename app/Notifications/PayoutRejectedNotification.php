<?php

namespace App\Notifications;

use App\Models\Payout;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

/**
 * Tells the organizer their payout or cancellation request was rejected, and why.
 */
class PayoutRejectedNotification extends Notification implements ShouldQueue
{
    use Queueable;

    public function __construct(public Payout $payout) {}

    /**
     * @return array<int, string>
     */
    public function via(object $notifiable): array
    {
        return ['mail'];
    }

    public function toMail(object $notifiable): MailMessage
    {
        $payout = $this->payout->loadMissing('event');

        if ($payout->is_cancellation) {
            return (new MailMessage)
                ->subject(__('Cancellation rejected: :event', ['event' => $payout->event->title]))
                ->line(__('We did not cancel :event. It goes ahead as planned and its tickets are on sale again.', ['event' => $payout->event->title]))
                ->line(__('Remarks: :remarks', ['remarks' => $payout->remarks]))
                ->line(__('If it still has to be cancelled, sort this out and ask again.'))
                ->action(__('See your events'), route('organizer.events.index'));
        }

        return (new MailMessage)
            ->subject(__('Payout request rejected: :event', ['event' => $payout->event->title]))
            ->line(__('We could not approve your payout request for :event.', ['event' => $payout->event->title]))
            ->line(__('Remarks: :remarks', ['remarks' => $payout->remarks]))
            ->line(__('Your money is safe. Once this is sorted out, request the payout again.'))
            ->action(__('See your payouts'), route('organizer.payouts.index'));
    }
}
