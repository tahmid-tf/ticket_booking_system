<?php

namespace App\Notifications;

use App\Models\TicketDeletionRequest;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

/**
 * Tells an owner that a manager wants a ticket deleted.
 */
class TicketDeletionRequestedNotification extends Notification implements ShouldQueue
{
    use Queueable;

    public function __construct(public TicketDeletionRequest $deletionRequest) {}

    /**
     * @return array<int, string>
     */
    public function via(object $notifiable): array
    {
        return ['mail'];
    }

    public function toMail(object $notifiable): MailMessage
    {
        $request = $this->deletionRequest->loadMissing(['ticket.event', 'order']);

        return (new MailMessage)
            ->subject(__(':name asked to delete ticket :number', ['name' => $request->requested_by_name, 'number' => $request->ticket->number]))
            ->line(__(':name asked to delete ticket :number for :event (order :order).', [
                'name' => $request->requested_by_name,
                'number' => $request->ticket->number,
                'event' => $request->ticket->event->title,
                'order' => $request->order->reference,
            ]))
            ->line(__('Reason: :reason', ['reason' => $request->reason]))
            ->action(__('Review the request'), route('organizer.deletion-requests.index'))
            ->line(__('The ticket keeps working until you approve the request.'));
    }
}
