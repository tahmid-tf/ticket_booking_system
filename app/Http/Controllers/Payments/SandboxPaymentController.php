<?php

namespace App\Http\Controllers\Payments;

use App\Enums\PaymentStatus;
use App\Http\Controllers\Controller;
use App\Support\Payments\PaymentManager;
use App\Support\Payments\SandboxGateway;
use Illuminate\Contracts\Cache\Repository;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Uri;
use Inertia\Inertia;
use Inertia\Response;

/**
 * Simulate the hosted checkout when the payment sandbox is enabled.
 */
class SandboxPaymentController extends Controller
{
    public function __construct(private Repository $cache) {}

    public function show(string $reference): Response
    {
        $checkout = $this->checkout($reference);

        return Inertia::render('payments/sandbox', [
            'reference' => $reference,
            'gateway' => $checkout['gateway'],
            'amount' => $checkout['amount'],
            'description' => $checkout['description'],
            'status' => $checkout['status'],
        ]);
    }

    public function complete(Request $request, string $reference): RedirectResponse
    {
        $checkout = $this->checkout($reference);
        $outcome = $request->validate(['outcome' => ['required', 'in:pay,cancel']])['outcome'];

        SandboxGateway::complete($this->cache, $reference, $outcome === 'pay' ? PaymentStatus::Succeeded : PaymentStatus::Cancelled);

        return redirect()->to((string) Uri::of($checkout['return_url'])->withQuery(['reference' => $reference]));
    }

    /**
     * Return the same 404 for a disabled sandbox and an unknown checkout reference.
     *
     * @return array{gateway: string, reference: string, amount: int, description: string, return_url: string, status: string}
     */
    private function checkout(string $reference): array
    {
        abort_unless(PaymentManager::sandboxEnabled(), 404);

        return SandboxGateway::find($this->cache, $reference) ?? abort(404);
    }
}
