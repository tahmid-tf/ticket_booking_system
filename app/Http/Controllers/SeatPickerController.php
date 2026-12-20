<?php

namespace App\Http\Controllers;

use App\Models\Event;
use App\Models\Seat;
use App\Models\TicketType;
use App\Support\Checkout\Inventory;
use App\Support\Events\EventPricing;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

/**
 * The buyer's seat map. Taken seats are a separate prop so the page can poll
 * just that list every few seconds while the buyer chooses.
 */
class SeatPickerController extends Controller
{
    /**
     * Match the venue's seat zones to the ticket prices for this event. Return to the
     * listing if the map or seated ticket types are missing.
     */
    public function show(Request $request, Event $event, Inventory $inventory, EventPricing $pricing): Response|RedirectResponse
    {
        $event->load(['seatMap', 'plan.commissionTiers', 'ticketTypes' => fn ($query) => $query->offered()->orderBy('sort_order')]);
        $seatedTypes = $event->ticketTypes->where('is_seated', true);

        if ($event->seatMap === null || $seatedTypes->isEmpty()) {
            return redirect()->route('events.show', $event);
        }

        $prices = $pricing->buyerPrices($event);
        $layout = $event->seatMap->layout;
        $zoneNames = collect($layout['zones'] ?? [])->keyBy('key');

        return Inertia::render('events/seats', [
            'event' => [
                'ulid' => $event->ulid,
                'slug' => $event->slug,
                'title' => $event->title,
                'starts_at' => $event->starts_at?->toIso8601String(),
                'is_on_sale' => $event->isOnSale(),
            ],
            'map' => [
                'width' => (int) ($layout['width'] ?? 1000),
                'height' => (int) ($layout['height'] ?? 700),
                'stage' => $layout['stage'] ?? null,
            ],
            'zones' => $seatedTypes->values()->map(fn (TicketType $type) => [
                'key' => $type->price_zone,
                'name' => $zoneNames[$type->price_zone]['name'] ?? $type->name,
                'ticket_name' => $type->name,
                'color' => $zoneNames[$type->price_zone]['color'] ?? '#e11d48',
                'buyer_price' => $prices[$type->id] ?? $type->price,
                'on_sale' => ($type->sales_start_at === null || $type->sales_start_at->isPast()) && ($type->sales_end_at === null || $type->sales_end_at->isFuture()),
            ]),
            'seats' => Inertia::once(fn () => Seat::where('seat_map_id', $event->seat_map_id)
                ->whereIn('price_zone', $seatedTypes->pluck('price_zone'))
                ->orderBy('id')
                ->get(['id', 'row', 'number', 'label', 'x', 'y', 'price_zone', 'is_accessible'])
                ->map(fn (Seat $seat) => [
                    'id' => $seat->id,
                    'row' => $seat->row,
                    'number' => $seat->number,
                    'label' => $seat->label,
                    'x' => (float) $seat->x,
                    'y' => (float) $seat->y,
                    'zone' => $seat->price_zone,
                    'accessible' => $seat->is_accessible,
                ])),
            'taken' => fn () => $inventory->unavailableSeatIds($event),
            'maxSeats' => min(Inventory::MAX_SEATS_PER_ORDER, (int) $seatedTypes->max('max_per_order')),
        ]);
    }
}
