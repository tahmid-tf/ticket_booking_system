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
 * Where gateways send the buyer back. Query parameters are never trusted: the
 * payment is verified server to server before anything changes.
 */
class PaymentReturnController extends Controller
{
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
