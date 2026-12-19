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
 * Tells finance staff that an organizer asked for an event's payout.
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
            ->subject(__('Payout request: :event', ['event' => $payout->event->title]))
            ->line(__(':organization asked for the payout of :event.', ['organization' => $payout->organization->name, 'event' => $payout->event->title]))
            ->line(__('Amount: :amount', ['amount' => Money::format($payout->amount)]));

        if (filled($payout->request_note)) {
            $mail->line(__('Their note: :note', ['note' => $payout->request_note]));
        }

        return $mail->action(__('Review the request'), PayoutResource::getUrl('view', ['record' => $payout->event], panel: 'admin'));
    }
}
