<?php

namespace App\Http\Controllers\Organizer;

use App\Enums\OrderStatus;
use App\Enums\RefundStatus;
use App\Enums\TicketStatus;
use App\Http\Controllers\Controller;
use App\Models\Event;
use App\Models\Order;
use App\Models\Organization;
use App\Models\Payment;
use App\Models\Refund;
use App\Models\Ticket;
use App\Support\Checkout\CheckoutException;
use App\Support\Checkout\Refunds;
use App\Support\Money;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response;

/**
 * Order lookup and refunds for organizers.
 */
class OrderController extends Controller
{
    /** Statuses an organizer looks through; abandoned checkouts stay hidden. */
    private const LISTED_STATUSES = [OrderStatus::Paid, OrderStatus::PartiallyRefunded, OrderStatus::Refunded];

    /** Status filter value for orders an organizer added by hand. */
    private const CUSTOM_ENTRY_FILTER = 'custom_entry';

    /**
     * Include deleted tickets in order history. The custom entry filter checks how an order
     * was created, independently of payment status.
     */
    public function index(Request $request): Response
    {
        $organization = $this->organization($request);
        Gate::authorize('viewSales', $organization);

        $filters = $request->validate([
            'search' => ['nullable', 'string', 'max:100'],
            'event' => ['nullable', 'string', 'size:26'],
            'status' => ['nullable', Rule::in([...array_map(fn (OrderStatus $status) => $status->value, self::LISTED_STATUSES), self::CUSTOM_ENTRY_FILTER])],
            'tickets' => ['nullable', Rule::in(['deleted'])],
        ]);

        $orders = Order::where('organization_id', $organization->id)
            ->whereIn('status', isset($filters['status']) && $filters['status'] !== self::CUSTOM_ENTRY_FILTER ? [$filters['status']] : self::LISTED_STATUSES)
            ->when(($filters['status'] ?? null) === self::CUSTOM_ENTRY_FILTER, fn (Builder $query) => $query->whereNotNull('entered_at'))
            ->when($filters['event'] ?? null, fn (Builder $query, string $ulid) => $query->whereHas('event', fn (Builder $event) => $event->where('ulid', $ulid)))
            ->when($filters['search'] ?? null, fn (Builder $query, string $search) => $this->search($query, $search))
            ->when(($filters['tickets'] ?? null) === 'deleted', fn (Builder $query) => $query->whereHas('tickets', fn (Builder $tickets) => $tickets->onlyTrashed()))
            ->with(['event:id,title', 'enteredBy:id,name', 'tickets' => fn ($query) => $query->withTrashed()->orderBy('id'), 'tickets.ticketType:id,name', 'pendingDeletionRequests:id,order_id,ticket_id'])
            ->withSum('items', 'quantity')
            ->latest('paid_at')
            ->latest('id')
            ->paginate(25)
            ->withQueryString()
            ->through(fn (Order $order) => [
                'ulid' => $order->ulid,
                'reference' => $order->reference,
                'buyer' => $order->buyer_name,
                'contact' => $order->buyer_phone ?? $order->buyer_email,
                'event' => $order->event->title,
                'tickets' => (int) $order->items_sum_quantity,
                'total' => $order->total,
                'gateway' => $order->paymentLabel(),
                'custom_entry' => $order->isCustomEntry(),
                'entered_by' => $order->enteredBy?->name,
                'remarks' => $order->remarks,
                'ticket_numbers' => $order->tickets->map(fn (Ticket $ticket) => ['number' => $ticket->number, 'status' => $ticket->trashed() ? 'deleted' : $ticket->status->value])->values(),
                'deletable_tickets' => $order->tickets
                    ->filter(fn (Ticket $ticket) => ! $ticket->trashed() && $ticket->status === TicketStatus::Valid && $ticket->checked_in_at === null)
                    ->map(fn (Ticket $ticket) => [
                        'ulid' => $ticket->ulid,
                        'number' => $ticket->number,
                        'holder' => $ticket->holder_name,
                        'type' => $ticket->ticketType?->name,
                        'deletion_requested' => $order->pendingDeletionRequests->contains('ticket_id', $ticket->id),
                    ])
                    ->values(),
                'status' => $order->status->value,
                'paid_at' => $order->paid_at?->toIso8601String(),
            ]);

        return Inertia::render('organizer/orders/index', [
            'orders' => $orders,
            'filters' => ['search' => $filters['search'] ?? '', 'event' => $filters['event'] ?? '', 'status' => $filters['status'] ?? '', 'tickets' => $filters['tickets'] ?? ''],
            'events' => $this->eventOptions($organization),
            'canAddCustomEntries' => $request->user()->can('addCustomEntries', $organization),
            'canDeleteTickets' => $request->user()->can('deleteTickets', $organization),
            'canRequestDeletion' => $request->user()->can('requestTicketDeletion', $organization),
        ]);
    }

    public function show(Request $request, Order $order): Response
    {
        $organization = $this->authorizeOrder($request, $order, 'viewSales');

        $order->load(['event:id,ulid,title,starts_at', 'items.ticketType:id,name', 'tickets' => fn ($query) => $query->withTrashed()->orderBy('id'), 'tickets.ticketType:id,name', 'tickets.seat:id,label', 'payments', 'refunds.requester:id,name', 'promoCode:id,code', 'enteredBy:id,name', 'ticketDeletions', 'pendingDeletionRequests']);
        $deletions = $order->ticketDeletions->sortBy('id')->keyBy('ticket_id');
        $refunded = (int) $order->refunds->whereIn('status', [RefundStatus::Succeeded, RefundStatus::Pending, RefundStatus::Processing])->sum('amount');

        return Inertia::render('organizer/orders/show', [
            'order' => [
                'ulid' => $order->ulid,
                'reference' => $order->reference,
                'status' => $order->status->value,
                'buyer' => ['name' => $order->buyer_name, 'phone' => $order->buyer_phone, 'email' => $order->buyer_email],
                'event' => ['ulid' => $order->event->ulid, 'title' => $order->event->title, 'starts_at' => $order->event->starts_at?->toIso8601String()],
                'paid_at' => $order->paid_at?->toIso8601String(),
                'gateway' => $order->paymentLabel(),
                'custom_entry' => $order->isCustomEntry() ? ['by' => $order->enteredBy?->name, 'at' => $order->entered_at->toIso8601String(), 'remarks' => $order->remarks] : null,
                'promo_code' => $order->promoCode?->code,
                'fee_mode' => $order->fee_snapshot['fee_mode'] ?? null,
                'amounts' => [
                    'subtotal' => $order->subtotal,
                    'discount' => $order->discount,
                    'platform_fee' => $order->platform_fee,
                    'gateway_fee' => $order->gateway_fee,
                    'vat' => $order->vat,
                    'total' => $order->total,
                    'organizer_net' => $order->organizer_net,
                    'refunded' => $refunded,
                    'refundable' => max(0, $order->total - $refunded),
                ],
                'items' => $order->items->map(fn ($item) => ['name' => $item->ticketType?->name, 'quantity' => $item->quantity, 'unit_price' => $item->unit_price, 'total' => $item->unit_price * $item->quantity]),
                'tickets' => $order->tickets->map(fn (Ticket $ticket) => [
                    'ulid' => $ticket->ulid,
                    'number' => $ticket->number,
                    'type' => $ticket->ticketType?->name,
                    'seat' => $ticket->seat?->label,
                    'holder' => $ticket->holder_name,
                    'phone' => $ticket->holder_phone,
                    'status' => $ticket->status->value,
                    'checked_in_at' => $ticket->checked_in_at?->toIso8601String(),
                    'deletion' => $ticket->trashed() && ($deletion = $deletions->get($ticket->id)) ? ['reason' => $deletion->reason, 'by' => $deletion->deleted_by_name, 'at' => $deletion->created_at->toIso8601String()] : null,
                    'deletion_request' => ($pending = $order->pendingDeletionRequests->firstWhere('ticket_id', $ticket->id)) ? ['by' => $pending->requested_by_name, 'reason' => $pending->reason] : null,
                ]),
                'payments' => $order->payments->map(fn (Payment $payment) => [
                    'gateway' => $payment->gateway->getLabel(),
                    'method' => $payment->method,
                    'reference' => $payment->gateway_txn_id,
                    'amount' => $payment->amount,
                    'status' => $payment->status->value,
                    'at' => ($payment->succeeded_at ?? $payment->created_at)->toIso8601String(),
                ]),
                'refunds' => $order->refunds->sortByDesc('id')->values()->map(fn (Refund $refund) => [
                    'amount' => $refund->amount,
                    'includes_fees' => $refund->includes_fees,
                    'reason' => $refund->reason,
                    'status' => $refund->status->value,
                    'by' => $refund->requester?->name,
                    'at' => $refund->created_at->toIso8601String(),
                ]),
            ],
            'canRefund' => $order->isPaid() && $request->user()->can('refundOrders', $organization),
            'canDeleteTickets' => $request->user()->can('deleteTickets', $organization),
            'canRequestDeletion' => $request->user()->can('requestTicketDeletion', $organization),
        ]);
    }

    /**
     * Pass partial amounts in paisa. A null amount tells Refunds to process the whole order
     * and release unused tickets.
     */
    public function refund(Request $request, Order $order, Refunds $refunds): RedirectResponse
    {
        $this->authorizeOrder($request, $order, 'refundOrders');

        $validated = $request->validate([
            'type' => ['required', Rule::in(['full', 'partial'])],
            'include_fees' => ['boolean'],
            'amount' => ['required_if:type,partial', 'nullable', 'decimal:0,2', 'min:1'],
            'reason' => ['required', 'string', 'max:500'],
        ]);

        try {
            $refund = $refunds->refundOrder(
                $order,
                $validated['reason'],
                $request->user(),
                includeFees: $validated['type'] === 'full' && $request->boolean('include_fees'),
                amount: $validated['type'] === 'partial' ? Money::fromTaka((string) $validated['amount']) : null,
            );
        } catch (CheckoutException $exception) {
            throw ValidationException::withMessages(['amount' => $exception->getMessage()]);
        }

        activity('orders')->causedBy($request->user())->performedOn($order)->withProperties(['refund_id' => $refund->id, 'amount' => $refund->amount, 'reason' => $refund->reason])->log('order_refunded');

        return back()->with($refund->status === RefundStatus::Failed ? 'error' : 'success', match ($refund->status) {
            RefundStatus::Failed => __('The payment provider refused the refund. Nothing was changed; try again or contact support.'),
            RefundStatus::Pending => __('Refund recorded. This payment method is refunded by our team, usually within 3 working days.'),
            default => __('Refund sent to the buyer\'s original payment method.'),
        });
    }

    /**
     * Match a reference, ticket code, buyer name, phone or email.
     *
     * @param  Builder<Order>  $query
     */
    private function search(Builder $query, string $search): void
    {
        $search = trim($search);
        $digits = preg_replace('/\D/', '', $search);

        $query->where(function (Builder $query) use ($search, $digits) {
            $query->where('reference', strtoupper($search))
                ->orWhere('buyer_name', 'like', '%'.addcslashes($search, '%_\\').'%')
                ->orWhere('buyer_email', 'like', '%'.addcslashes($search, '%_\\').'%')
                ->orWhereHas('tickets', fn (Builder $tickets) => $tickets->where('short_code', $search)->orWhere('number', $search)->orWhere('holder_name', 'like', '%'.addcslashes($search, '%_\\').'%'));

            if (strlen($digits) >= 6) {
                $query->orWhere('buyer_phone', 'like', '%'.substr($digits, -10));
            }
        });
    }

    /**
     * @return list<array{ulid: string, title: string}>
     */
    private function eventOptions(Organization $organization): array
    {
        return $organization->events()->whereHas('orders')->latest('starts_at')->get(['ulid', 'title'])
            ->map(fn (Event $event) => ['ulid' => $event->ulid, 'title' => $event->title])->all();
    }

    private function authorizeOrder(Request $request, Order $order, string $ability): Organization
    {
        $organization = $this->organization($request);
        abort_unless($order->organization_id === $organization->id, 404);
        Gate::authorize($ability, $organization);

        return $organization;
    }

    private function organization(Request $request): Organization
    {
        return $request->attributes->get('organization');
    }
}
