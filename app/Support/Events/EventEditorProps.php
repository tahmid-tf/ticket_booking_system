<?php

namespace App\Support\Events;

use App\Models\Category;
use App\Models\City;
use App\Models\Event;
use App\Models\Organization;
use App\Models\PromoCode;
use App\Models\SeatMap;
use App\Models\TicketType;
use App\Models\Venue;
use App\Support\SeatMaps\SeatMapLayout;

/**
 * Builds the props for the event wizard pages.
 */
class EventEditorProps
{
    public const STEPS = ['basics', 'schedule', 'tickets', 'publish'];

    public function __construct(private EventPublisher $publisher, private EventPricing $pricing) {}

    /**
     * @return array<string, mixed>
     */
    public function for(Event $event, Organization $organization, string $step): array
    {
        $event->load(['ticketTypes' => fn ($query) => $query->orderBy('sort_order'), 'promoCodes' => fn ($query) => $query->orderBy('id'), 'venue', 'seatMap', 'plan']);

        return [
            'step' => $step,
            'event' => $this->event($event),
            'checklist' => $this->publisher->checklist($event),
        ] + $this->options($organization, $event);
    }

    /**
     * Options for a brand-new event (step 1 before the draft exists).
     *
     * @return array<string, mixed>
     */
    public function options(Organization $organization, ?Event $event = null): array
    {
        $locale = app()->getLocale();

        return [
            'categories' => Category::active()->get()->map(fn (Category $category) => ['id' => $category->id, 'name' => $category->localizedName($locale), 'hue' => (int) $category->hue]),
            'cities' => City::active()->get()->map(fn (City $city) => ['id' => $city->id, 'name' => $city->localizedName($locale), 'latitude' => $city->latitude, 'longitude' => $city->longitude]),
            'venues' => Venue::query()
                ->where(fn ($query) => $query->whereNull('organization_id')->orWhere('organization_id', $organization->id))
                ->with(['seatMaps' => fn ($query) => $query->latest('version')])
                ->orderBy('name')
                ->get()
                ->map(fn (Venue $venue) => [
                    'id' => $venue->id,
                    'name' => $venue->name,
                    'address' => $venue->address,
                    'city_id' => $venue->city_id,
                    'latitude' => $venue->latitude,
                    'longitude' => $venue->longitude,
                    'map_place' => $venue->map_place,
                    'map_url' => $venue->map_url,
                    'capacity' => $venue->capacity,
                    'is_own' => $venue->organization_id === $organization->id,
                    'seat_maps' => $venue->seatMaps->map(fn (SeatMap $seatMap) => $this->seatMapSummary($seatMap))->values(),
                ]),
        ];
    }

    /**
     * @return array<string, mixed>
     */
    private function event(Event $event): array
    {
        // Drafts sell under the plan they would publish with.
        $fees = $this->pricing->ticketFees((clone $event)->setRelation('plan', $event->sellingPlan()));

        return [
            'ulid' => $event->ulid,
            'slug' => $event->slug,
            'status' => $event->status->value,
            'title' => $event->title,
            'category_id' => $event->category_id,
            'summary' => $event->summary,
            'description' => $event->description,
            'tags' => $event->tags ?? [],
            'lineup' => $event->lineup ?? [],
            'visibility' => $event->visibility->value,
            'cover_url' => $event->coverUrl(),
            'is_online' => $event->is_online,
            'venue_id' => $event->venue_id,
            'city_id' => $event->city_id,
            'starts_at' => LocalTime::toInput($event->starts_at),
            'ends_at' => LocalTime::toInput($event->ends_at),
            'doors_at' => LocalTime::toInput($event->doors_at),
            'seat_map_id' => $event->seat_map_id,
            'ticket_types' => $event->ticketTypes->map(fn (TicketType $type) => [
                'id' => $type->id,
                'name' => $type->name,
                'description' => $type->description,
                'price' => $type->price,
                'buyer_price' => $fees[$type->id]->buyerPrice,
                'fees' => [
                    'gateway' => $fees[$type->id]->gatewayPerTicket,
                    'gateway_bps' => $fees[$type->id]->gatewayBps,
                    'service' => $fees[$type->id]->commissionPerTicket - $fees[$type->id]->roundingPerTicket,
                    'rounding' => $fees[$type->id]->roundingPerTicket,
                ],
                'quantity' => $type->quantity,
                'quantity_sold' => $type->quantity_sold,
                'min_per_order' => $type->min_per_order,
                'max_per_order' => $type->max_per_order,
                'is_seated' => $type->is_seated,
                'price_zone' => $type->price_zone,
                'is_hidden' => $type->is_hidden,
            ])->values(),
            'promo_codes' => $event->promoCodes->map(fn (PromoCode $code) => [
                'id' => $code->id,
                'code' => $code->code,
                'discount_type' => $code->discount_type->value,
                'discount_value' => $code->discount_value,
                'max_uses' => $code->max_uses,
                'uses' => $code->uses,
            ])->values(),
            'has_sales' => $event->ticketTypes->sum('quantity_sold') > 0,
            'review_notes' => $event->review_notes,
            'cancellation_reason' => $event->cancellation_reason,
            'published_at' => $event->published_at?->toIso8601String(),
        ];
    }

    /**
     * Give the ticket editor the sellable capacity of each price zone, including a zero
     * count for zones with no available layout seats.
     *
     * @return array<string, mixed>
     */
    public function seatMapSummary(SeatMap $seatMap): array
    {
        $layout = $seatMap->layout;
        $zoneSeats = isset($layout['sections']) ? SeatMapLayout::fromArray($layout)->sellableSeatsByZone() : [];

        return [
            'id' => $seatMap->id,
            'label' => $seatMap->label(),
            'seat_count' => $seatMap->seat_count,
            'zones' => collect($layout['zones'] ?? [])->map(fn (array $zone) => $zone + ['seats' => $zoneSeats[$zone['key']] ?? 0])->values(),
        ];
    }
}
