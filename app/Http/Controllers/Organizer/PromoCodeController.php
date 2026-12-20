<?php

namespace App\Http\Controllers\Organizer;

use App\Enums\OrderStatus;
use App\Http\Controllers\Controller;
use App\Models\Organization;
use App\Models\PromoCode;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Inertia\Inertia;
use Inertia\Response;

/**
 * How promo codes performed. Codes themselves are created in the event wizard.
 */
class PromoCodeController extends Controller
{
    /**
     * Include refunded orders when reporting how often a code was used. Pending checkouts
     * do not count as redemptions.
     */
    public function index(Request $request): Response
    {
        $organization = $this->organization($request);
        Gate::authorize('viewSales', $organization);

        $sold = fn ($query) => $query->whereIn('status', [OrderStatus::Paid, OrderStatus::PartiallyRefunded, OrderStatus::Refunded]);

        $codes = PromoCode::whereHas('event', fn ($query) => $query->where('organization_id', $organization->id))
            ->with('event:id,ulid,title')
            ->withCount(['orders as orders_count' => $sold])
            ->withSum(['orders as discount_total' => $sold], 'discount')
            ->withSum(['orders as revenue_total' => $sold], 'subtotal')
            ->latest('id')
            ->get();

        return Inertia::render('organizer/promo-codes/index', [
            'codes' => $codes->map(fn (PromoCode $code) => [
                'id' => $code->id,
                'code' => $code->code,
                'event' => ['ulid' => $code->event->ulid, 'title' => $code->event->title],
                'discount_type' => $code->discount_type->value,
                'discount_value' => $code->discount_value,
                'uses' => $code->uses,
                'max_uses' => $code->max_uses,
                'orders' => (int) $code->orders_count,
                'discount_total' => (int) $code->discount_total,
                'revenue' => (int) $code->revenue_total - (int) $code->discount_total,
                'is_active' => $code->is_active,
                'ends_at' => $code->ends_at?->toIso8601String(),
            ]),
            'canManage' => $request->user()->can('managePromoCodes', $organization),
        ]);
    }

    public function toggle(Request $request, PromoCode $promoCode): RedirectResponse
    {
        $organization = $this->organization($request);
        abort_unless($promoCode->event->organization_id === $organization->id, 404);
        Gate::authorize('managePromoCodes', $organization);

        $promoCode->update(['is_active' => ! $promoCode->is_active]);

        return back()->with('success', $promoCode->is_active ? __('Promo code :code is on.', ['code' => $promoCode->code]) : __('Promo code :code is paused.', ['code' => $promoCode->code]));
    }

    private function organization(Request $request): Organization
    {
        return $request->attributes->get('organization');
    }
}
