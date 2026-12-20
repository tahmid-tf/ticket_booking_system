<?php

namespace App\Http\Controllers;

use App\Enums\OrderStatus;
use App\Enums\PaymentGateway;
use App\Http\Requests\Checkout\UpdateCheckoutDetailsRequest;
use App\Models\Event;
use App\Models\EventQuestion;
use App\Models\Order;
use App\Models\OrderItem;
use App\Support\Access\BuyerLimits;
use App\Support\Access\Turnstile;
use App\Support\Access\WaitingRoom;
use App\Support\Checkout\CheckoutAccess;
use App\Support\Checkout\CheckoutException;
use App\Support\Checkout\Inventory;
use App\Support\Checkout\OrderFulfiller;
use App\Support\Checkout\OrderPricer;
use App\Support\Payments\PaymentManager;
use App\Support\Payments\PaymentProcessor;
use App\Support\PhoneOtp;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response;
use Symfony\Component\HttpFoundation\Response as HttpResponse;

/**
 * Hold tickets while a guest or signed-in buyer enters their details. Check the phone number
 * when required, then start payment.
 */
class CheckoutController extends Controller
{
    private const OTP_PURPOSE = 'checkout';

    public function __construct(
        private Inventory $inventory,
        private OrderPricer $pricer,
        private PaymentProcessor $processor,
        private PaymentManager $payments,
        private WaitingRoom $waitingRoom,
        private BuyerLimits $buyerLimits,
    ) {}

    /**
     * Hold the chosen tickets or seats and open checkout.
     */
    public function store(Request $request, Event $event): RedirectResponse
    {
        $validated = $request->validate([
            'tickets' => ['array', 'max:20'],
            'tickets.*' => ['integer', 'min:0', 'max:100'],
            'seats' => ['array', 'max:'.Inventory::MAX_SEATS_PER_ORDER],
            'seats.*' => ['integer'],
        ]);

        if (! $this->waitingRoom->admits($event, $request)) {
            return redirect()->route('events.queue', $event);
        }

        $user = $request->user();

        try {
            $adding = array_sum(array_map('intval', $validated['tickets'] ?? [])) + count(array_unique($validated['seats'] ?? []));
            $this->buyerLimits->ensure($event, $adding, $user?->id, $user?->phone, $user?->email);

            $order = $this->inventory->reserve($event, $validated['tickets'] ?? [], $validated['seats'] ?? [], $request->session()->getId(), $user);
        } catch (CheckoutException $exception) {
            return back()->with('error', $exception->getMessage());
        }

        $this->pricer->price($order);
        CheckoutAccess::grant($request, $order);

        return redirect()->route('checkout.show', $order);
    }

    /**
     * Only reopen checkout for an active reservation. Release expired holds before sending
     * the buyer to the order status page.
     */
    public function show(Request $request, Order $order): Response|RedirectResponse
    {
        CheckoutAccess::authorize($request, $order);

        if (! $order->isPending()) {
            return redirect()->route('orders.show', $order);
        }

        if ($order->isExpired()) {
            $this->inventory->release($order, OrderStatus::Cancelled, 'hold_expired');

            return redirect()->route('orders.show', $order);
        }

        $order->load(['event.venue', 'event.city', 'items.ticketType', 'items.seat', 'promoCode']);
        $event = $order->event;
        $locale = app()->getLocale();

        return Inertia::render('checkout/show', [
            'order' => [
                'ulid' => $order->ulid,
                'reference' => $order->reference,
                'expires_at' => $order->expires_at->toIso8601String(),
                'buyer' => ['name' => $order->buyer_name, 'email' => $order->buyer_email, 'phone' => $order->buyer_phone],
                'details_complete' => $this->detailsComplete($order),
                'attendees' => $order->checkout_data['attendees'] ?? [],
                'answers' => $order->checkout_data['answers'] ?? ['order' => (object) [], 'attendees' => []],
                'lines' => $order->items->sortBy('id')->values()->map(fn (OrderItem $item) => [
                    'id' => $item->id,
                    'name' => $item->ticketType->name,
                    'seat' => $item->seat?->label,
                    'quantity' => $item->quantity,
                    'unit_price' => $item->unit_price,
                    'unit_discount' => $item->unit_discount,
                    'buyer_unit_price' => $item->unit_price - $item->unit_discount + $item->unit_fee,
                    'total' => $item->total,
                ]),
                'ticket_count' => (int) $order->items->sum('quantity'),
                'subtotal' => $order->subtotal,
                'discount' => $order->discount,
                'fees' => $order->total - ($order->subtotal - $order->discount),
                'has_vat' => $order->vat > 0,
                'total' => $order->total,
                'promo_code' => $order->promoCode?->code,
                'promo_discount' => $order->promoCode ? ['type' => $order->promoCode->discount_type->value, 'value' => $order->promoCode->discount_value] : null,
            ],
            'event' => [
                'slug' => $event->slug,
                'title' => $event->title,
                'starts_at' => $event->starts_at?->toIso8601String(),
                'ends_at' => $event->ends_at?->toIso8601String(),
                'venue' => $event->is_online ? null : $event->venue?->name,
                'city' => $event->city?->localizedName($locale),
                'is_online' => $event->is_online,
                'requires_phone_otp' => $event->requires_phone_otp,
                'requires_attendee_names' => $event->needsAttendeeNames(),
                'requires_id_check' => $event->requires_id_check,
                'max_per_buyer' => $event->max_per_buyer,
            ],
            'questions' => $event->questions()->orderBy('sort_order')->get()->map(fn (EventQuestion $question) => [
                'id' => $question->id,
                'label' => $question->label,
                'type' => $question->type->value,
                'options' => $question->options ?? [],
                'is_required' => $question->is_required,
                'per_attendee' => $question->per_attendee,
            ]),
            'phoneVerified' => CheckoutAccess::phoneVerified($request, $order->buyer_phone),
            'gateways' => array_map(fn (PaymentGateway $gateway) => $gateway->value, $this->payments->checkoutGateways()),
            'sandbox' => PaymentManager::sandboxEnabled(),
            'turnstileSiteKey' => Turnstile::siteKey(),
        ]);
    }

    /**
     * Check the buyer's limit again with the supplied phone and email. Keep attendee
     * answers on the order until payment creates the tickets.
     */
    public function updateDetails(UpdateCheckoutDetailsRequest $request, Order $order): RedirectResponse
    {
        $this->authorizePending($request, $order);
        $details = $request->details();

        try {
            $this->buyerLimits->ensureForOrder($order, $details['phone'], $details['email']);
        } catch (CheckoutException $exception) {
            throw ValidationException::withMessages(['phone' => $exception->getMessage()]);
        }

        $order->update([
            'buyer_name' => $details['name'],
            'buyer_email' => $details['email'],
            'buyer_phone' => $details['phone'],
            'checkout_data' => ['attendees' => $details['attendees'], 'answers' => $details['answers']],
        ]);

        return redirect()->route('checkout.show', $order);
    }

    /**
     * Recalculate the order with an eligible event code so the discount and ticket fees
     * reflect the same prices.
     */
    public function applyPromo(Request $request, Order $order): RedirectResponse
    {
        $this->authorizePending($request, $order);
        $code = (string) $request->validate(['code' => ['required', 'string', 'max:40']])['code'];
        $promo = $this->pricer->findPromo($order, $code);

        if ($promo === null) {
            throw ValidationException::withMessages(['code' => __('This promo code is not valid for this event.')]);
        }

        $this->pricer->price($order, $promo);

        return redirect()->route('checkout.show', $order)->with('success', __('Promo code applied.'));
    }

    public function removePromo(Request $request, Order $order): RedirectResponse
    {
        $this->authorizePending($request, $order);
        $this->pricer->price($order);

        return redirect()->route('checkout.show', $order);
    }

    public function sendOtp(Request $request, Order $order, PhoneOtp $otp): RedirectResponse
    {
        $this->authorizePending($request, $order);

        if ($order->buyer_phone === null) {
            throw ValidationException::withMessages(['code' => __('Add your mobile number first.')]);
        }

        $otp->send($order->buyer_phone, self::OTP_PURPOSE, 'code');

        return redirect()->route('checkout.show', $order)->with('success', __('We sent a 6-digit code to your phone.'));
    }

    /**
     * Remember the verified phone in this checkout session. Changing the order to another
     * number requires proof for that number.
     */
    public function verifyOtp(Request $request, Order $order, PhoneOtp $otp): RedirectResponse
    {
        $this->authorizePending($request, $order);
        $code = (string) $request->validate(['code' => ['required', 'digits:6']])['code'];

        if ($order->buyer_phone === null || ! $otp->verify($order->buyer_phone, self::OTP_PURPOSE, $code)) {
            throw ValidationException::withMessages(['code' => __('That code is not right or has expired.')]);
        }

        CheckoutAccess::markPhoneVerified($request, $order->buyer_phone);

        return redirect()->route('checkout.show', $order);
    }

    /**
     * Recheck the hold, buyer limits and required verification before charging. Issue free
     * tickets here and redirect paid orders to the selected gateway.
     */
    public function pay(Request $request, Order $order, OrderFulfiller $fulfiller, Turnstile $turnstile): HttpResponse
    {
        $this->authorizePending($request, $order);
        $turnstile->ensure($request->input(Turnstile::FIELD), $request->ip());

        if (! $this->detailsComplete($order)) {
            return redirect()->route('checkout.show', $order)->with('error', __('Please add your details first.'));
        }

        if ($order->event->requires_phone_otp && ! CheckoutAccess::phoneVerified($request, $order->buyer_phone)) {
            return redirect()->route('checkout.show', $order)->with('error', __('Please verify your phone number first.'));
        }

        if ($order->isExpired()) {
            $this->inventory->release($order, OrderStatus::Cancelled, 'hold_expired');

            return redirect()->route('orders.show', $order);
        }

        try {
            $this->buyerLimits->ensureForOrder($order);
        } catch (CheckoutException $exception) {
            return redirect()->route('checkout.show', $order)->with('error', $exception->getMessage());
        }

        // Free orders have no gateway callback. Use the same order lock and
        // fulfillment path as PaymentProcessor so a second submit cannot issue tickets twice.
        if ($order->total === 0) {
            try {
                DB::transaction(function () use ($order, $fulfiller) {
                    $locked = Order::whereKey($order->id)->lockForUpdate()->firstOrFail();

                    if ($locked->isPending()) {
                        $locked->update(['gateway' => PaymentGateway::Free]);
                        $fulfiller->fulfil($locked) || throw new CheckoutException(__('These tickets are no longer available.'));
                    }
                });
            } catch (CheckoutException $exception) {
                return redirect()->route('events.show', $order->event->slug)->with('error', $exception->getMessage());
            }

            return redirect()->route('orders.show', $order);
        }

        $gateway = PaymentGateway::from($request->validate([
            'gateway' => ['required', Rule::in(array_map(fn (PaymentGateway $gateway) => $gateway->value, $this->payments->checkoutGateways()))],
        ])['gateway']);

        try {
            $session = $this->processor->begin($order, $gateway);
        } catch (CheckoutException $exception) {
            return redirect()->route('checkout.show', $order)->with('error', $exception->getMessage());
        } catch (\Throwable $exception) {
            report($exception);

            return redirect()->route('checkout.show', $order)->with('error', __('We could not reach the payment provider. Please try again or pick another method.'));
        }

        return Inertia::location($session->redirectUrl);
    }

    /**
     * Return the held tickets to inventory before sending the buyer back to the event.
     */
    public function cancel(Request $request, Order $order): RedirectResponse
    {
        $this->authorizePending($request, $order);
        $this->inventory->release($order, OrderStatus::Cancelled, 'cancelled_by_buyer');

        return redirect()->route('events.show', $order->event->slug)->with('success', __('Your tickets were released.'));
    }

    private function authorizePending(Request $request, Order $order): void
    {
        CheckoutAccess::authorize($request, $order);
        abort_unless($order->isPending(), 409, __('This order is already closed.'));
    }

    /**
     * Require saved checkout data as well as contact details. A signed-in buyer may already
     * have all three contact fields filled before submitting the form.
     */
    private function detailsComplete(Order $order): bool
    {
        return filled($order->buyer_name) && filled($order->buyer_email) && filled($order->buyer_phone) && $order->checkout_data !== null;
    }
}
