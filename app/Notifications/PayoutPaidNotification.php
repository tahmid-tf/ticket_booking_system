<?php

namespace App\Notifications;

use App\Models\Payout;
use App\Support\Money;
use App\Support\Payouts\EventPayouts;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

/**
 * Tells the organizer their money was sent, with the transaction copy
 * attached, or that their event is cancelled and buyers need their money back.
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
            ->subject($payout->is_cancellation
                ? __('Your event is cancelled: :event', ['event' => $payout->event->title])
                : __('Payout sent: :event', ['event' => $payout->event->title]));

        if ($payout->is_cancellation) {
            $mail->line(__(':event is cancelled and its tickets no longer work. We are telling your buyers by email.', ['event' => $payout->event->title]));
        }

        if ($payout->amount > 0) {
            $mail->line(__('We sent :amount for :event.', ['amount' => Money::format($payout->amount), 'event' => $payout->event->title]));
        }

        if ($payout->amount > 0 && $payout->account !== null) {
            $mail->line(__('Sent to: :account', ['account' => $payout->account->display_hint]));
        }

        if (filled($payout->reference)) {
            $mail->line(__('Transaction reference: :reference', ['reference' => $payout->reference]));
        }

        if (filled($payout->remarks)) {
            $mail->line(__('Remarks: :remarks', ['remarks' => $payout->remarks]));
        }

        if (($proof = $payout->proof()) !== null) {
            $mail->line(__('The transaction copy is attached.'))->attach($proof->getPath(), ['as' => $proof->file_name, 'mime' => $proof->mime_type]);
        }

        $owed = $payout->is_cancellation ? app(EventPayouts::class)->owedToBuyers($payout->event) : 0;

        if ($owed > 0) {
            return $mail
                ->line(__('You now have to refund your buyers: :amount in ticket prices. Their names, phone numbers and what they paid are on your Orders page.', ['amount' => Money::format($owed)]))
                ->action(__('See who to refund'), route('organizer.orders.index', ['event' => $payout->event->ulid]));
        }

        return $mail->action(__('See your payouts'), route('organizer.payouts.index'));
    }
}
