<?php

namespace App\Jobs;

use App\Enums\MessageStatus;
use App\Mail\AttendeeMessageMail;
use App\Models\AttendeeMessage;
use App\Models\EmailLog;
use App\Support\Messaging\AttendeeMessenger;
use App\Support\Sms\SmsManager;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Illuminate\Queue\Attributes\Queue;
use Illuminate\Support\Facades\Mail;
use Throwable;

/**
 * Send each recipient the organizer's message once. Log individual failures because retrying
 * the whole list would charge for duplicate messages.
 */
#[Queue('notifications')]
class SendAttendeeMessage implements ShouldQueue
{
    use Queueable;

    public int $tries = 1;

    public int $timeout = 1800;

    public function __construct(public AttendeeMessage $attendeeMessage) {}

    /**
     * Count successful and failed recipients separately. A partially delivered message
     * keeps its sent status, with the failed count available for review.
     */
    public function handle(AttendeeMessenger $messenger, SmsManager $sms): void
    {
        $message = $this->attendeeMessage;
        $sent = 0;
        $failed = 0;

        foreach ($messenger->recipients($message->event, $message->channel, $message->audience) as $contact) {
            $delivered = $message->channel === 'sms'
                ? $sms->sendMessage($contact, $message->body, $message, $message->organization)->status !== MessageStatus::Failed
                : $this->email($message, $contact);

            $delivered ? $sent++ : $failed++;
        }

        $message->update(['sent' => $sent, 'failed' => $failed, 'status' => $sent === 0 && $failed > 0 ? MessageStatus::Failed : MessageStatus::Sent]);
    }

    /**
     * Mark the whole message as failed if the job stops before it can save the recipient
     * totals.
     */
    public function failed(?Throwable $exception): void
    {
        $this->attendeeMessage->update(['status' => MessageStatus::Failed]);
    }

    /**
     * Log a failed address and return false so the job can continue sending to the
     * remaining recipients.
     */
    private function email(AttendeeMessage $message, string $to): bool
    {
        $log = EmailLog::create([
            'related_type' => $message->getMorphClass(),
            'related_id' => $message->id,
            'to' => $to,
            'subject' => (string) $message->subject,
            'mailable' => AttendeeMessageMail::class,
            'status' => MessageStatus::Queued,
        ]);

        try {
            Mail::to($to)->send(new AttendeeMessageMail($message));
            $log->update(['status' => MessageStatus::Sent]);

            return true;
        } catch (Throwable $exception) {
            report($exception);
            $log->update(['status' => MessageStatus::Failed, 'error' => mb_substr($exception->getMessage(), 0, 500)]);

            return false;
        }
    }
}
