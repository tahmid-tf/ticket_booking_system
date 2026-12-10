<?php

namespace App\Support\Events;

use App\Models\Addon;
use App\Models\Category;
use App\Models\City;
use App\Models\Event;
use App\Models\EventQuestion;
use App\Models\EventSession;
use App\Models\Organization;
use App\Models\Plan;
use App\Models\PromoCode;
use App\Models\SeatMap;
use App\Models\TicketType;
use App\Models\Venue;
use App\Support\Billing\FeeCalculator;
use App\Support\Billing\FeeQuote;
use App\Support\Billing\TicketLine;
use App\Support\SeatMaps\SeatMapLayout;

/**
 * Builds the props for the event wizard pages.
 */
class EventEditorProps
{
    public const STEPS = ['basics', 'schedule', 'tickets', 'fees', 'publish'];

    public function __construct(private EventPublisher $publisher, private FeeCalculator $calculator) {}

    /**
     * @return array<string, mixed>
     */
    public function for(Event $event, Organization $organization, string $step): array
    {
        $event->load(['ticketTypes' => fn ($query) => $query->orderBy('sort_order'), 'promoCodes', 'questions' => fn ($query) => $query->orderBy('sort_order'), 'sessions' => fn ($query) => $query->orderBy('starts_at'), 'addons', 'venue', 'seatMap', 'plan']);

        return [
            'step' => $step,
            'event' => $this->event($event),
            'checklist' => $this->publisher->checklist($event),
            'fees' => in_array($step, ['fees', 'publish'], true) ? $this->fees($event) : null,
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
        $payPerEvent = Plan::available()->whereNotNull('per_event_price')->first();
        $currentPlan = $organization->currentPlan();

        return [
            'categories' => Category::active()->get()->map(fn (Category $category) => ['id' => $category->id, 'name' => $category->localizedName($locale)]),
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
                    'capacity' => $venue->capacity,
                    'is_own' => $venue->organization_id === $organization->id,
                    'seat_maps' => $venue->seatMaps->map(fn (SeatMap $seatMap) => $this->seatMapSummary($seatMap))->values(),
                ]),
            'addons' => Addon::active()->get()->map(fn (Addon $addon) => [
                'slug' => $addon->slug,
                'name' => $addon->name,
                'description' => $addon->description,
                'pricing' => $addon->pricing->value,
                'price' => $addon->price,
                'unit_label' => $addon->unit_label,
                'included' => match ($addon->slug) {
                    'seat-map' => (bool) $currentPlan?->hasFeature('seat_maps'),
                    'waiting-room' => (bool) $currentPlan?->hasFeature('waiting_room') || (bool) $currentPlan?->hasFeature('everything_in_pro'),
                    default => false,
                },
            ]),
            'plans' => [
                'current' => $currentPlan?->only(['slug', 'name', 'commission_bps', 'per_ticket_fixed']),
                'pay_per_event' => $payPerEvent?->only(['slug', 'name', 'per_event_price', 'commission_bps', 'per_ticket_fixed']),
            ],
        ];
    }

    /**
     * @return array<string, mixed>
     */
    private function event(Event $event): array
    {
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
            'sessions' => $event->sessions->map(fn (EventSession $session) => [
                'name' => $session->name,
                'starts_at' => LocalTime::toInput($session->starts_at),
                'ends_at' => LocalTime::toInput($session->ends_at),
            ])->values(),
            'seat_map_id' => $event->seat_map_id,
            'sales_start_at' => LocalTime::toInput($event->sales_start_at),
            'sales_end_at' => LocalTime::toInput($event->sales_end_at),
            'requires_attendee_names' => $event->requires_attendee_names,
            'requires_phone_otp' => $event->requires_phone_otp,
            'max_per_buyer' => $event->max_per_buyer,
            'waiting_room' => $event->waiting_room,
            'waiting_room_rate' => $event->waiting_room_rate,
            'requires_id_check' => $event->requires_id_check,
            'transfer_policy' => $event->transfer_policy->value,
            'rotating_qr' => $event->rotating_qr,
            'fee_mode' => $event->fee_mode->value,
            'uses_pay_per_event' => $event->plan?->per_event_price !== null,
            'addons' => (object) $event->addons->mapWithKeys(fn (Addon $addon) => [$addon->slug => $addon->pivot->quantity])->all(),
            'ticket_types' => $event->ticketTypes->map(fn (TicketType $type) => [
                'id' => $type->id,
                'name' => $type->name,
                'description' => $type->description,
                'price' => $type->price,
                'quantity' => $type->quantity,
                'quantity_sold' => $type->quantity_sold,
                'min_per_order' => $type->min_per_order,
                'max_per_order' => $type->max_per_order,
                'sales_start_at' => LocalTime::toInput($type->sales_start_at),
                'sales_end_at' => LocalTime::toInput($type->sales_end_at),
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
                'ends_at' => LocalTime::toInput($code->ends_at),
                'is_active' => $code->is_active,
            ])->values(),
            'questions' => $event->questions->map(fn (EventQuestion $question) => [
                'id' => $question->id,
                'label' => $question->label,
                'type' => $question->type->value,
                'options' => $question->options ?? [],
                'is_required' => $question->is_required,
                'per_attendee' => $question->per_attendee,
            ])->values(),
            'has_sales' => $event->ticketTypes->sum('quantity_sold') > 0,
            'review_notes' => $event->review_notes,
            'cancellation_reason' => $event->cancellation_reason,
            'published_at' => $event->published_at?->toIso8601String(),
        ];
    }

    /**
     * Fees if every ticket sells, under the plan this event would publish with.
     *
     * @return array<string, mixed>|null
     */
    private function fees(Event $event): ?array
    {
        $tickets = $event->ticketTypes->map(fn (TicketType $type) => new TicketLine($type->name, $type->price, $type->quantity))->values()->all();
        $plan = $event->plan?->per_event_price !== null ? $event->plan : ($event->organization->currentPlan() ?? $event->plan);

        if ($tickets === [] || $plan === null) {
            return null;
        }

        $plan->loadMissing('commissionTiers');
        $addons = $event->addons->mapWithKeys(fn (Addon $addon) => [$addon->slug => $addon->pivot->quantity])->all();
        $breakdown = $this->calculator->calculate(new FeeQuote($plan, $tickets, $event->fee_mode, addons: $addons));
        $planCost = $plan->per_event_price ?? 0;

        return [
            'plan' => $plan->only(['slug', 'name']),
            'breakdown' => $breakdown->toArray(),
            'plan_cost' => $planCost,
            'net' => $breakdown->payout - $planCost,
        ];
    }

    /**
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
