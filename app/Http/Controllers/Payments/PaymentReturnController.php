<?php

namespace App\Http\Controllers\Payments;

use App\Enums\OrderStatus;
use App\Http\Controllers\Controller;
use App\Models\Payment;
use App\Support\Checkout\CheckoutAccess;
use App\Support\Payments\PaymentProcessor;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Throwable;

/**
 * Handle the buyer's return from checkout. Verify the payment directly with the gateway
 * before changing the order.
 */
class PaymentReturnController extends Controller
{
    /**
     * Send the buyer to the order page even if the gateway is temporarily unreachable. The
     * payment can still be confirmed after the redirect.
     */
    public function __invoke(Request $request, Payment $payment, PaymentProcessor $processor): RedirectResponse
    {
        // The payment ULID is only known to this checkout and the gateway, so it
        // proves the buyer started it (they may come back in another browser, e.g. the bKash app).
        CheckoutAccess::grant($request, $payment->order);

        try {
            $order = $processor->confirm($payment);
        } catch (Throwable $exception) {
            report($exception);

            return redirect()->route('orders.show', $payment->order)->with('error', __('We are confirming your payment. This page will update shortly.'));
        }

        if ($order->status === OrderStatus::Pending) {
            return redirect()->route('checkout.show', $order)->with('error', __('The payment was not completed. You have not been charged. Try again or pick another method.'));
        }

        return redirect()->route('orders.show', $order);
    }
}
