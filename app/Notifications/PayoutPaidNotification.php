<?php

namespace App\Notifications;

use App\Models\Payout;
use App\Support\Money;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

/**
 * Tells the organizer their money was sent, with the transaction copy attached.
 */
class PayoutPaidNotification extends Notification implements ShouldQueue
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
        $payout = $this->payout->loadMissing(['event', 'account']);

        $mail = (new MailMessage)
            ->subject(__('Payout sent: :event', ['event' => $payout->event->title]))
            ->line(__('We sent :amount for :event.', ['amount' => Money::format($payout->amount), 'event' => $payout->event->title]));

        if ($payout->account !== null) {
            $mail->line(__('Sent to: :account', ['account' => $payout->account->display_hint]));
        }

        $mail->line(__('Transaction reference: :reference', ['reference' => $payout->reference]));

        if (filled($payout->remarks)) {
            $mail->line(__('Remarks: :remarks', ['remarks' => $payout->remarks]));
        }

        if (($proof = $payout->proof()) !== null) {
            $mail->line(__('The transaction copy is attached.'))->attach($proof->getPath(), ['as' => $proof->file_name, 'mime' => $proof->mime_type]);
        }

        return $mail->action(__('See your payouts'), route('organizer.payouts.index'));
    }
}
