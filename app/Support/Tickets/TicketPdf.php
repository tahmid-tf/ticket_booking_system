<?php

namespace App\Support\Tickets;

use App\Models\Ticket;
use Barryvdh\DomPDF\Facade\Pdf;
use Illuminate\Database\Eloquent\Collection as EloquentCollection;
use Illuminate\Support\Collection;
use Illuminate\Support\Traits\Localizable;

/**
 * Printable tickets: one A4 page per ticket with QR, barcode and event details.
 * Labels are English: dompdf's bundled fonts cannot shape Bangla script.
 */
final class TicketPdf
{
    use Localizable;

    /**
     * @param  Collection<int, Ticket>  $tickets
     */
    public static function render(Collection $tickets): string
    {
        EloquentCollection::make($tickets)->loadMissing(['event.venue', 'event.city', 'event.gates', 'ticketType', 'seat', 'order']);

        return (new self)->withLocale('en', fn () => Pdf::loadView('tickets.pdf', [
            'tickets' => $tickets->map(fn (Ticket $ticket) => [
                'ticket' => $ticket,
                'qr' => $ticket->event->rotating_qr ? null : TicketCodes::dataUri(TicketCodes::qrPng($ticket->qrPayload())),
                'barcode' => $ticket->event->rotating_qr ? null : TicketCodes::dataUri(TicketCodes::barcodePng($ticket->short_code)),
                'link' => $ticket->event->rotating_qr ? TicketLinks::ticket($ticket) : null,
                'gates' => $ticket->gateNames(),
            ]),
        ])->setPaper('a4')->setOption('isFontSubsettingEnabled', true)->output());
    }

    public static function filename(string $reference): string
    {
        return 'tickets-'.strtolower($reference).'.pdf';
    }
}
