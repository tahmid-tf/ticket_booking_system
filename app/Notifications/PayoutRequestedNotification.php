<?php

namespace App\Notifications;

use App\Filament\Resources\Payouts\PayoutResource;
use App\Models\Payout;
use App\Support\Money;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

/**
 * Tells finance staff that an organizer asked for an event's payout, or to cancel an event.
 */
class PayoutRequestedNotification extends Notification implements ShouldQueue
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
        $payout = $this->payout->loadMissing(['event', 'organization']);

        $mail = (new MailMessage)
            ->subject($payout->is_cancellation
                ? __('Cancellation request: :event', ['event' => $payout->event->title])
                : __('Payout request: :event', ['event' => $payout->event->title]))
            ->line($payout->is_cancellation
                ? __(':organization wants to cancel :event. Ticket sales have stopped until you answer.', ['organization' => $payout->organization->name, 'event' => $payout->event->title])
                : __(':organization asked for the payout of :event.', ['organization' => $payout->organization->name, 'event' => $payout->event->title]))
            ->line(__('Amount: :amount', ['amount' => Money::format($payout->amount)]));

        if (filled($payout->request_note)) {
            $mail->line($payout->is_cancellation ? __('Reason: :reason', ['reason' => $payout->request_note]) : __('Their note: :note', ['note' => $payout->request_note]));
        }

        return $mail->action(__('Review the request'), PayoutResource::getUrl('view', ['record' => $payout->event], panel: 'admin'));
    }
}
