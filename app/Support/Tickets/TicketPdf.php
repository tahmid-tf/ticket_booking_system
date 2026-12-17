<?php

namespace App\Support\Tickets;

use App\Models\Ticket;
use App\Support\Money;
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
        return Pdf::loadHTML(self::html($tickets))->setPaper('a4')->setOption('isFontSubsettingEnabled', true)->output();
    }

    /**
     * The printable tickets as HTML, before dompdf turns them into a PDF.
     *
     * @param  Collection<int, Ticket>  $tickets
     */
    public static function html(Collection $tickets): string
    {
        EloquentCollection::make($tickets)->loadMissing(['event.venue', 'event.city', 'event.gates', 'event.organization', 'ticketType', 'seat', 'order', 'orderItem']);

        return (new self)->withLocale('en', fn () => view('tickets.pdf', [
            'tickets' => $tickets->map(fn (Ticket $ticket) => [
                'ticket' => $ticket,
                'qr' => $ticket->event->rotating_qr ? null : TicketCodes::dataUri(TicketCodes::qrPng($ticket->qrPayload())),
                'barcode' => $ticket->event->rotating_qr ? null : TicketCodes::dataUri(TicketCodes::barcodePng($ticket->short_code)),
                'link' => $ticket->event->rotating_qr ? TicketLinks::ticket($ticket) : null,
                'gates' => $ticket->gateNames(),
                'attendee' => self::attendee($ticket),
                'price' => self::price($ticket),
                'doors' => $ticket->event->doors_at?->timezone(config('brand.display_timezone'))->format('g:i A'),
                'purchased' => $ticket->order->paid_at?->timezone(config('brand.display_timezone'))->format('j M Y, g:i A'),
            ]),
        ])->render());
    }

    /**
     * The ticket holder's contact details, falling back to the buyer's when the
     * ticket has none of its own, plus the buyer's name when someone else booked.
     *
     * @return array{name: ?string, phone: ?string, email: ?string, booked_by: ?string}
     */
    private static function attendee(Ticket $ticket): array
    {
        $order = $ticket->order;
        $name = $ticket->holder_name ?? $order->buyer_name;

        return [
            'name' => $name,
            'phone' => $ticket->holder_phone ?? $order->buyer_phone,
            'email' => $ticket->holder_email ?? $order->buyer_email,
            'booked_by' => $order->buyer_name !== null && $order->buyer_name !== $name ? $order->buyer_name : null,
        ];
    }

    /**
     * What the buyer paid for this ticket, in taka. Labels use "BDT": the PDF
     * font has no taka sign.
     *
     * @return array{paid: string, face: ?string}|null
     */
    private static function price(Ticket $ticket): ?array
    {
        $item = $ticket->orderItem;

        if ($item === null) {
            return null;
        }

        $paid = $item->unit_price + $item->unit_fee - $item->unit_discount;

        if ($paid <= 0) {
            return ['paid' => __('Free'), 'face' => null];
        }

        return [
            'paid' => 'BDT '.Money::format($paid, symbol: false),
            'face' => $paid !== $item->unit_price ? 'BDT '.Money::format($item->unit_price, symbol: false) : null,
        ];
    }

    public static function filename(string $reference): string
    {
        return 'tickets-'.strtolower($reference).'.pdf';
    }
}
