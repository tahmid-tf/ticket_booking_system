<?php

namespace App\Http\Controllers\Organizer;

use App\Enums\InvoiceStatus;
use App\Enums\PaymentGateway;
use App\Enums\SubscriptionStatus;
use App\Http\Controllers\Controller;
use App\Models\Organization;
use App\Models\Plan;
use App\Models\SubscriptionInvoice;
use App\Models\TaxRule;
use App\Support\Billing\SubscriptionBilling;
use App\Support\Payments\CheckoutRequest;
use App\Support\Payments\PaymentManager;
use Barryvdh\DomPDF\Facade\Pdf;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Traits\Localizable;
use Illuminate\Validation\Rule;
use Inertia\Inertia;
use Inertia\Response;
use Symfony\Component\HttpFoundation\Response as HttpResponse;

/**
 * Handle plan changes and invoice payments for the current organization.
 * SubscriptionBilling applies the billing rules after payment verification.
 */
class BillingController extends Controller
{
    use Localizable;

    public function __construct(private SubscriptionBilling $billing, private PaymentManager $payments) {}

    public function index(Request $request): Response
    {
        $organization = $this->organization($request);
        Gate::authorize('manageBilling', $organization);

        $current = $organization->activeSubscription()->with(['plan', 'scheduledPlan'])->first();
        $pastDue = $current === null && $organization->subscriptions()->where('status', SubscriptionStatus::PastDue)->exists();

        return Inertia::render('organizer/billing', [
            'vatPercent' => TaxRule::vatBps() / 100,
            'current' => [
                'plan' => $organization->currentPlan()?->only(['slug', 'name']),
                'status' => $current?->status->value ?? ($pastDue ? SubscriptionStatus::PastDue->value : null),
                'period_end' => $current?->plan->monthly_price > 0 ? $current->current_period_end?->toIso8601String() : null,
                'scheduled_plan' => $current?->scheduledPlan?->only(['slug', 'name']),
            ],
            'plans' => Plan::available()->whereNull('per_event_price')->get()->map(function (Plan $plan) use ($organization) {
                $preview = $this->billing->preview($organization, $plan);

                return [
                    'slug' => $plan->slug,
                    'name' => $plan->name,
                    'description' => $plan->description,
                    'monthly_price' => $plan->monthly_price,
                    'commission_bps' => $plan->commission_bps,
                    'per_ticket_fixed' => $plan->per_ticket_fixed,
                    'outcome' => $preview['outcome'],
                    'amount_due' => $preview['amount_due'],
                    'credit' => $preview['credit'],
                    'effective_at' => $preview['effective_at']?->toIso8601String(),
                ];
            }),
            'invoices' => $organization->subscriptionInvoices()->whereIn('status', [InvoiceStatus::Open, InvoiceStatus::Paid])
                ->latest('id')->limit(24)->get()
                ->map(fn (SubscriptionInvoice $invoice) => $this->invoiceSummary($invoice)),
        ]);
    }

    public function changePlan(Request $request): RedirectResponse
    {
        $organization = $this->organization($request);
        Gate::authorize('manageBilling', $organization);

        $validated = $request->validate(['plan' => ['required', 'string', Rule::exists('plans', 'slug')]]);
        $change = $this->billing->changePlan($organization, Plan::where('slug', $validated['plan'])->firstOrFail(), $request->user());

        if ($change->needsPayment()) {
            return redirect()->route('organizer.billing.invoices.show', $change->invoice);
        }

        return back()->with('success', $change->effectiveAt?->isFuture()
            ? __('Your plan changes on :date. You keep your current plan until then.', ['date' => $change->effectiveAt->format('j M Y')])
            : __('Plan updated.'));
    }

    public function cancelScheduledChange(Request $request): RedirectResponse
    {
        $organization = $this->organization($request);
        Gate::authorize('manageBilling', $organization);

        $this->billing->cancelScheduledChange($organization, $request->user());

        return back()->with('success', __('You will stay on your current plan.'));
    }

    public function showInvoice(Request $request, SubscriptionInvoice $invoice): Response
    {
        $this->authorizeInvoice($request, $invoice);

        return Inertia::render('organizer/billing-invoice', [
            'invoice' => $this->invoiceSummary($invoice) + [
                'subtotal' => $invoice->subtotal,
                'credit' => $invoice->credit,
                'vat' => $invoice->vat,
                'plan_price' => $invoice->subtotal + $invoice->credit,
            ],
            'gateways' => array_map(fn (PaymentGateway $gateway) => ['value' => $gateway->value, 'label' => $gateway->getLabel()], $this->payments->subscriptionGateways()),
            'sandbox' => PaymentManager::sandboxEnabled(),
        ]);
    }

    /**
     * Save the gateway and its reference on the invoice so the returning payment can be
     * matched to this checkout.
     */
    public function checkout(Request $request, SubscriptionInvoice $invoice): HttpResponse
    {
        $this->authorizeInvoice($request, $invoice);

        $validated = $request->validate([
            'gateway' => ['required', Rule::in(array_map(fn (PaymentGateway $gateway) => $gateway->value, $this->payments->subscriptionGateways()))],
        ]);

        if (! $invoice->isPayable()) {
            return redirect()->route('organizer.billing')->with('error', __('This invoice cannot be paid any more.'));
        }

        $gateway = PaymentGateway::from($validated['gateway']);
        $user = $request->user();

        $session = $this->payments->gateway($gateway)->checkout(new CheckoutRequest(
            reference: $invoice->ulid,
            amount: $invoice->total,
            description: __(':brand invoice :number', ['brand' => config('brand.name'), 'number' => $invoice->number]),
            returnUrl: route('organizer.billing.invoices.return', [$invoice, $gateway->value]),
            customerName: $user->name,
            customerPhone: $user->phone,
            customerEmail: $user->email,
        ));

        $invoice->update(['gateway' => $gateway, 'gateway_reference' => $session->gatewayReference]);

        return Inertia::location($session->redirectUrl);
    }

    /**
     * Match the gateway and reference to the invoice before asking the provider to verify
     * payment. SubscriptionBilling applies the verified result.
     */
    public function handleReturn(Request $request, SubscriptionInvoice $invoice, PaymentGateway $gateway): RedirectResponse
    {
        $this->authorizeInvoice($request, $invoice);

        // Sandbox and Stripe send ?reference=; bKash and EPS send their own parameters,
        // so fall back to the reference stored when checkout started.
        $reference = (string) $request->query('reference', $invoice->gateway_reference);

        if ($reference === '' || $reference !== $invoice->gateway_reference || $invoice->gateway !== $gateway) {
            return redirect()->route('organizer.billing.invoices.show', $invoice)->with('error', __('We could not match this payment to the invoice.'));
        }

        $result = $this->payments->gateway($gateway)->verify($reference);

        if ($this->billing->markPaid($invoice, $gateway, $result)) {
            return redirect()->route('organizer.billing')->with('success', __('Payment received. Thank you!'));
        }

        return redirect()->route('organizer.billing.invoices.show', $invoice)
            ->with('error', __('The payment was not completed. You have not been charged.'));
    }

    public function download(Request $request, SubscriptionInvoice $invoice): HttpResponse
    {
        $this->authorizeInvoice($request, $invoice);

        $invoice->loadMissing(['organization', 'plan']);

        // Tax invoices are issued in English (the PDF font has no Bangla glyphs).
        $pdf = $this->withLocale('en', fn () => Pdf::loadView('invoices.subscription', ['invoice' => $invoice])->output());

        return response($pdf, 200, [
            'Content-Type' => 'application/pdf',
            'Content-Disposition' => 'attachment; filename="'.$invoice->number.'.pdf"',
        ]);
    }

    /**
     * @return array<string, mixed>
     */
    private function invoiceSummary(SubscriptionInvoice $invoice): array
    {
        return [
            'ulid' => $invoice->ulid,
            'number' => $invoice->number,
            'description' => $invoice->description,
            'total' => $invoice->total,
            'status' => $invoice->status->value,
            'due_at' => $invoice->due_at?->toIso8601String(),
            'paid_at' => $invoice->paid_at?->toIso8601String(),
            'payable' => $invoice->isPayable(),
        ];
    }

    private function authorizeInvoice(Request $request, SubscriptionInvoice $invoice): void
    {
        $organization = $this->organization($request);

        abort_unless($invoice->organization_id === $organization->id, 404);
        Gate::authorize('manageBilling', $organization);
    }

    private function organization(Request $request): Organization
    {
        return $request->attributes->get('organization');
    }
}
