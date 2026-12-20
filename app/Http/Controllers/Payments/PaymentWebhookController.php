<?php

namespace App\Http\Controllers\Payments;

use App\Enums\PaymentGateway;
use App\Http\Controllers\Controller;
use App\Jobs\ConfirmPayment;
use App\Models\Payment;
use App\Models\PaymentWebhook;
use App\Support\Payments\InvalidWebhook;
use App\Support\Payments\PaymentManager;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/**
 * Gateway webhooks. Each notice is stored once (gateway + event id), then the
 * payment is re-verified by a queued, retry-safe job.
 */
class PaymentWebhookController extends Controller
{
    /**
     * Skip notices already processed. For a new notice, queue verification of the matching
     * payment and record when the lookup found no match.
     */
    public function __invoke(Request $request, PaymentGateway $gateway, PaymentManager $payments): JsonResponse
    {
        try {
            $notice = $payments->gateway($gateway)->parseWebhook($request);
        } catch (InvalidWebhook) {
            return response()->json(['error' => 'invalid_signature'], 400);
        }

        if ($notice === null) {
            return response()->json(['status' => 'ignored']);
        }

        $webhook = PaymentWebhook::firstOrCreate(
            ['gateway' => $gateway, 'event_id' => $notice->eventId],
            ['type' => $notice->type, 'payload' => $notice->payload],
        );

        if ($webhook->processed_at !== null) {
            return response()->json(['status' => 'duplicate']);
        }

        $payment = $notice->gatewayReference === null ? null
            : Payment::where('gateway', $gateway)->where('gateway_payment_id', $notice->gatewayReference)->first();

        if ($payment !== null) {
            ConfirmPayment::dispatch($payment);
        }

        $webhook->update(['processed_at' => now(), 'error' => $payment === null ? 'payment_not_found' : null]);

        return response()->json(['status' => 'accepted']);
    }
}
