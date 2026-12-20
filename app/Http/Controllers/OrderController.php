<?php

namespace App\Http\Controllers;

use App\Enums\EventStatus;
use App\Enums\PaymentStatus;
use App\Models\Order;
use App\Models\Payment;
use App\Models\Ticket;
use App\Support\Checkout\CheckoutAccess;
use App\Support\Payments\PaymentProcessor;
use App\Support\Tickets\TicketLinks;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;
use Inertia\Inertia;
use Inertia\Response;

/**
 * Show tickets after payment and explain what happened if checkout failed.
 */
class OrderController extends Controller
{
    private const RECHECK_SECONDS = 15;

    /**
     * Show the latest payment state and schedule a follow-up check when confirmation is
     * still pending. Only paid orders get ticket download links.
     */
    public function show(Request $request, Order $order, PaymentProcessor $processor): Response
    {
        CheckoutAccess::authorize($request, $order);

        $order->load(['event.venue', 'event.city', 'tickets.ticketType', 'tickets.seat', 'payments' => fn ($query) => $query->latest('id')]);
        $event = $order->event;
        $latestPayment = $order->payments->first();
        $this->recheck($order, $latestPayment, $processor);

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
                    'number' => $ticket->number,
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
                'is_cancelled' => $event->status === EventStatus::Cancelled,
            ],
        ]);
    }

    /**
     * Ask the gateway again while the buyer waits, after this response is sent, so a
     * payment that could not be confirmed on return settles without the queue.
     */
    private function recheck(Order $order, ?Payment $payment, PaymentProcessor $processor): void
    {
        if (! $order->isPending() || $payment?->status !== PaymentStatus::Initiated || ! Cache::add("payment-recheck:{$payment->id}", true, self::RECHECK_SECONDS)) {
            return;
        }

        defer(fn () => rescue(fn () => $processor->confirm($payment)))->always();
    }
}
