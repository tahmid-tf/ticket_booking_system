<?php

namespace App\Mail;

use App\Models\AttendeeMessage;
use Illuminate\Bus\Queueable;
use Illuminate\Mail\Mailable;
use Illuminate\Mail\Mailables\Address;
use Illuminate\Mail\Mailables\Content;
use Illuminate\Mail\Mailables\Envelope;
use Illuminate\Queue\SerializesModels;

/**
 * An organizer's update to the people holding tickets for their event.
 */
class AttendeeMessageMail extends Mailable
{
    use Queueable, SerializesModels;

    public function __construct(public AttendeeMessage $attendeeMessage) {}

    public function envelope(): Envelope
    {
        $organization = $this->attendeeMessage->organization;

        return new Envelope(
            subject: (string) $this->attendeeMessage->subject,
            replyTo: $organization->email ? [new Address($organization->email, $organization->name)] : [],
        );
    }

    public function content(): Content
    {
        return new Content(view: 'mail.attendee-message', with: [
            'event' => $this->attendeeMessage->event,
            'organization' => $this->attendeeMessage->organization,
            'body' => $this->attendeeMessage->body,
        ]);
    }
}
