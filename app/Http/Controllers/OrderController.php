<?php

namespace App\Http\Controllers;

use App\Models\Order;
use App\Models\Ticket;
use App\Support\Checkout\CheckoutAccess;
use App\Support\Tickets\TicketLinks;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

/**
 * The order confirmation page: tickets when paid, or what went wrong.
 */
class OrderController extends Controller
{
    public function show(Request $request, Order $order): Response
    {
        CheckoutAccess::authorize($request, $order);

        $order->load(['event.venue', 'event.city', 'tickets.ticketType', 'tickets.seat', 'payments' => fn ($query) => $query->latest('id')]);
        $event = $order->event;
        $latestPayment = $order->payments->first();

        return Inertia::render('checkout/success', [
            'order' => [
                'ulid' => $order->ulid,
                'reference' => $order->reference,
                'status' => $order->status->value,
                'failure_reason' => $order->failure_reason,
                'payment_status' => $latestPayment?->status->value,
                'total' => $order->total,
                'buyer_email' => $order->buyer_email,
                'buyer_phone' => $order->buyer_phone,
                'paid_at' => $order->paid_at?->toIso8601String(),
                'tickets_url' => $order->isPaid() ? TicketLinks::order($order) : null,
                'pdf_url' => $order->isPaid() ? TicketLinks::orderPdf($order) : null,
                'tickets' => $order->tickets->map(fn (Ticket $ticket) => [
                    'ulid' => $ticket->ulid,
                    'type' => $ticket->ticketType->name,
                    'seat' => $ticket->seat?->label,
                    'holder' => $ticket->holder_name,
                    'short_code' => $ticket->short_code,
                    'status' => $ticket->status->value,
                ]),
            ],
            'event' => [
                'slug' => $event->slug,
                'title' => $event->title,
                'starts_at' => $event->starts_at?->toIso8601String(),
                'ends_at' => $event->ends_at?->toIso8601String(),
                'venue' => $event->is_online ? null : $event->venue?->name,
                'address' => $event->venue?->address,
                'city' => $event->city?->localizedName(app()->getLocale()),
            ],
        ]);
    }
}
