<?php

namespace App\Mail;

use App\Models\Event;
use App\Models\Ticket;
use App\Support\Tickets\TicketPdf;
use Illuminate\Bus\Queueable;
use Illuminate\Mail\Attachment;
use Illuminate\Mail\Mailable;
use Illuminate\Mail\Mailables\Content;
use Illuminate\Mail\Mailables\Envelope;
use Illuminate\Queue\SerializesModels;
use Illuminate\Support\Collection;

/**
 * Tickets by email: a summary with a link to the mobile tickets, and the
 * printable PDF attached.
 */
class TicketsMail extends Mailable
{
    use Queueable, SerializesModels;

    /**
     * @param  Collection<int, Ticket>  $tickets
     */
    public function __construct(public Event $event, public Collection $tickets, public string $reference, public string $viewUrl, public ?string $transferredFrom = null) {}

    public function envelope(): Envelope
    {
        return new Envelope(subject: __('Your tickets for :event', ['event' => $this->event->title]));
    }

    public function content(): Content
    {
        return new Content(view: 'mail.tickets', with: [
            'event' => $this->event,
            'tickets' => $this->tickets,
            'reference' => $this->reference,
            'viewUrl' => $this->viewUrl,
            'transferredFrom' => $this->transferredFrom,
        ]);
    }

    /**
     * @return array<int, Attachment>
     */
    public function attachments(): array
    {
        return [
            Attachment::fromData(fn () => TicketPdf::render($this->tickets), TicketPdf::filename($this->reference))->withMime('application/pdf'),
        ];
    }
}
