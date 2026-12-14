<?php

namespace App\Http\Controllers\Organizer;

use App\Enums\EventStatus;
use App\Enums\EventVisibility;
use App\Enums\TransferPolicy;
use App\Http\Controllers\Controller;
use App\Http\Requests\Organizer\Events\UpdateBasicsRequest;
use App\Http\Requests\Organizer\Events\UpdateScheduleRequest;
use App\Http\Requests\Organizer\Events\UpdateTicketsRequest;
use App\Models\Addon;
use App\Models\Event;
use App\Models\Organization;
use App\Models\TicketType;
use App\Models\Venue;
use App\Support\Events\EventEditorProps;
use App\Support\Events\EventPublisher;
use App\Support\Events\LocalTime;
use App\Support\RichText;
use App\Support\SeatMaps\SeatMapLayout;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response;

class EventController extends Controller
{
    public function __construct(private EventPublisher $publisher, private EventEditorProps $props) {}

    public function index(Request $request): Response
    {
        $organization = $this->organization($request);
        Gate::authorize('view', $organization);

        $events = $organization->events()
            ->withSum('ticketTypes as capacity_total', 'quantity')
            ->withSum('ticketTypes as sold_total', 'quantity_sold')
            ->with(['venue:id,name', 'media'])
            ->orderByRaw('starts_at is null desc')
            ->orderByDesc('starts_at')
            ->get();

        return Inertia::render('organizer/events/index', [
            'events' => $events->map(fn (Event $event) => [
                'ulid' => $event->ulid,
                'slug' => $event->slug,
                'title' => $event->title,
                'status' => $event->status->value,
                'starts_at' => $event->starts_at?->toIso8601String(),
                'venue' => $event->is_online ? __('Online') : $event->venue?->name,
                'cover_url' => $event->coverUrl(),
                'capacity' => (int) $event->capacity_total,
                'sold' => (int) $event->sold_total,
                'review_notes' => $event->review_notes,
                'can_delete' => $event->isDraft() && (int) $event->sold_total === 0,
            ]),
            'canManage' => $request->user()->can('manageEvents', $organization),
        ]);
    }

    public function create(Request $request): Response
    {
        $organization = $this->organization($request);
        Gate::authorize('manageEvents', $organization);

        return Inertia::render('organizer/events/edit', ['step' => 'basics', 'event' => null, 'checklist' => []] + $this->props->options($organization));
    }

    public function store(UpdateBasicsRequest $request): RedirectResponse
    {
        $organization = $this->organization($request);
        Gate::authorize('manageEvents', $organization);

        $event = $organization->events()->create($this->basicsAttributes($request) + [
            'slug' => EventPublisher::uniqueSlug($request->string('title')),
            'status' => EventStatus::Draft,
            'plan_id' => $organization->currentPlan()->id,
        ]);

        activity('events')->causedBy($request->user())->performedOn($event)->log('event_created');

        return redirect()->route('organizer.events.edit', [$event, 'schedule']);
    }

    public function edit(Request $request, Event $event, string $step = 'basics'): Response
    {
        $this->authorizeEvent($request, $event, 'view');
        abort_unless(in_array($step, EventEditorProps::STEPS, true), 404);

        return Inertia::render('organizer/events/edit', $this->props->for($event, $this->organization($request), $step) + [
            'canManage' => $request->user()->can('update', $event),
        ]);
    }

    public function updateBasics(UpdateBasicsRequest $request, Event $event): RedirectResponse
    {
        $this->authorizeEvent($request, $event);

        $event->update($this->basicsAttributes($request));

        return back();
    }

    public function updateCover(Request $request, Event $event): RedirectResponse
    {
        $this->authorizeEvent($request, $event);

        $request->validate(['cover' => ['required', 'image', 'mimes:jpg,jpeg,png,webp', 'max:5120', 'dimensions:min_width=800,min_height=450']]);
        $event->addMediaFromRequest('cover')->toMediaCollection('cover');

        return back();
    }

    public function destroyCover(Request $request, Event $event): RedirectResponse
    {
        $this->authorizeEvent($request, $event);

        $event->clearMediaCollection('cover');

        return back();
    }

    public function updateSchedule(UpdateScheduleRequest $request, Event $event): RedirectResponse
    {
        $this->authorizeEvent($request, $event);

        $sessions = collect($request->array('sessions'))
            ->map(fn (array $session) => [
                'name' => $session['name'] ?? null,
                'starts_at' => LocalTime::fromInput($session['starts_at']),
                'ends_at' => LocalTime::fromInput($session['ends_at'] ?? null),
            ])
            ->sortBy('starts_at')
            ->values();

        $startsAt = $sessions->isNotEmpty() ? $sessions->first()['starts_at'] : LocalTime::fromInput($request->input('starts_at'));
        $endsAt = $sessions->isNotEmpty() ? ($sessions->max('ends_at') ?? $sessions->last()['starts_at']) : LocalTime::fromInput($request->input('ends_at'));

        DB::transaction(function () use ($event, $request, $sessions, $startsAt, $endsAt) {
            $venue = $request->boolean('is_online') ? null : $this->venueFor($request, $event);

            if ($event->seat_map_id !== null && $venue?->id !== $event->venue_id && $event->isLive()) {
                throw ValidationException::withMessages(['venue_id' => __('A seated event that is live cannot move to another venue.')]);
            }

            $event->update([
                'is_online' => $request->boolean('is_online'),
                'venue_id' => $venue?->id,
                'city_id' => $venue?->city_id ?? $event->city_id,
                'seat_map_id' => $venue?->id === $event->venue_id ? $event->seat_map_id : null,
                'starts_at' => $startsAt,
                'ends_at' => $endsAt,
                'doors_at' => LocalTime::fromInput($request->input('doors_at')),
                'capacity' => $venue?->capacity,
            ]);

            $event->sessions()->delete();
            $event->sessions()->createMany($sessions->count() > 1 ? $sessions->all() : []);
        });

        return back();
    }

    public function updateTickets(UpdateTicketsRequest $request, Event $event): RedirectResponse
    {
        $this->authorizeEvent($request, $event);

        $seatMap = $request->filled('seat_map_id')
            ? $event->venue?->seatMaps()->whereKey($request->integer('seat_map_id'))->first() ?? throw ValidationException::withMessages(['seat_map_id' => __('Choose a seat map from this venue.')])
            : null;

        if ($event->isLive() && $event->seat_map_id !== $seatMap?->id && $event->hasSales()) {
            throw ValidationException::withMessages(['seat_map_id' => __('The seat map cannot change after tickets are sold.')]);
        }

        $zoneSeats = $seatMap ? SeatMapLayout::fromArray($seatMap->layout)->sellableSeatsByZone() : [];

        DB::transaction(function () use ($request, $event, $seatMap, $zoneSeats) {
            $event->update([
                'seat_map_id' => $seatMap?->id,
                'sales_start_at' => LocalTime::fromInput($request->input('sales_start_at')),
                'sales_end_at' => LocalTime::fromInput($request->input('sales_end_at')),
                'requires_attendee_names' => $request->boolean('requires_attendee_names') || $request->boolean('requires_id_check'),
                'requires_phone_otp' => $request->boolean('requires_phone_otp'),
                'max_per_buyer' => $request->filled('max_per_buyer') ? $request->integer('max_per_buyer') : null,
                'waiting_room' => $request->boolean('waiting_room'),
                'waiting_room_rate' => $request->integer('waiting_room_rate', 200) ?: 200,
                'requires_id_check' => $request->boolean('requires_id_check'),
                'transfer_policy' => $request->enum('transfer_policy', TransferPolicy::class) ?? $event->transfer_policy,
                'rotating_qr' => $request->boolean('rotating_qr'),
            ]);

            $this->syncTicketTypes($event, $request->array('ticket_types'), $zoneSeats);
            $this->syncPromoCodes($event, $request->array('promo_codes'));
            $this->syncQuestions($event, $request->array('questions'));
            $this->syncRequiredAddons($event->refresh());
        });

        return back();
    }

    public function publish(Request $request, Event $event): RedirectResponse
    {
        $this->authorizeEvent($request, $event);

        $event = $this->publisher->submit($event, $request->user());

        return redirect()->route('organizer.events.index')->with('success', $event->status === EventStatus::Published
            ? __(':title is live.', ['title' => $event->title])
            : __('Thanks! We will review :title, usually within a few hours.', ['title' => $event->title]));
    }

    public function withdraw(Request $request, Event $event): RedirectResponse
    {
        $this->authorizeEvent($request, $event);
        abort_unless($event->status === EventStatus::InReview, 409);

        $event->update(['status' => EventStatus::Draft]);

        return back()->with('success', __('Moved back to drafts.'));
    }

    public function duplicate(Request $request, Event $event): RedirectResponse
    {
        $this->authorizeEvent($request, $event);

        $copy = $this->publisher->duplicate($event, $request->user());

        return redirect()->route('organizer.events.edit', [$copy, 'basics'])->with('success', __('Copied. Update the dates and publish when ready.'));
    }

    public function cancel(Request $request, Event $event): RedirectResponse
    {
        $this->authorizeEvent($request, $event);

        $validated = $request->validate(['reason' => ['required', 'string', 'min:10', 'max:1000']]);
        $this->publisher->cancel($event, $request->user(), $validated['reason']);

        return redirect()->route('organizer.events.index')->with('success', __(':title was cancelled. Ticket holders will be refunded.', ['title' => $event->title]));
    }

    public function destroy(Request $request, Event $event): RedirectResponse
    {
        $this->authorizeEvent($request, $event, 'delete');

        $event->delete();

        return redirect()->route('organizer.events.index')->with('success', __('Draft deleted.'));
    }

    /**
     * @return array<string, mixed>
     */
    private function basicsAttributes(UpdateBasicsRequest $request): array
    {
        $clean = fn (array $items) => array_values(array_unique(array_filter(array_map('trim', $items))));

        return [
            'title' => $request->string('title')->trim()->value(),
            'category_id' => $request->integer('category_id'),
            'summary' => $request->input('summary'),
            'description' => RichText::sanitize($request->input('description')),
            'tags' => $clean($request->array('tags')),
            'lineup' => $clean($request->array('lineup')),
            'visibility' => $request->input('visibility', EventVisibility::Public->value),
        ];
    }

    /**
     * The saved place the organizer picked, or the address they wrote. Written
     * addresses are kept as the organization's own venues, so the event page, search
     * and maps read every location the same way. A half-written address changes nothing.
     */
    private function venueFor(UpdateScheduleRequest $request, Event $event): ?Venue
    {
        if ($request->filled('venue_id')) {
            return Venue::find($request->integer('venue_id'));
        }

        if (! $request->filled(['venue_name', 'address', 'city_id'])) {
            return $event->venue;
        }

        $organization = $this->organization($request);
        $isOnMap = $request->filled(['latitude', 'longitude']);
        $place = [
            'name' => $request->string('venue_name')->trim()->value(),
            'address' => $request->string('address')->trim()->value(),
            'city_id' => $request->integer('city_id'),
            'latitude' => $request->input('latitude'),
            'longitude' => $request->input('longitude'),
            'map_place' => $isOnMap ? $request->input('map_place') : null,
            'map_url' => $isOnMap ? $request->input('map_url') : null,
        ];

        // Correct the address in place, but never under another event or a drawn seat map.
        if ($event->venue?->organization_id === $organization->id
            && $event->venue->seatMaps()->doesntExist()
            && Event::withTrashed()->where('venue_id', $event->venue_id)->whereKeyNot($event->id)->doesntExist()) {
            return tap($event->venue)->update($place);
        }

        return $organization->venues()->where($place)->first()
            ?? $organization->venues()->create($place + ['slug' => (Str::slug($place['name']) ?: 'venue').'-'.Str::lower(Str::random(5))]);
    }

    /**
     * @param  array<int, array<string, mixed>>  $rows
     * @param  array<string, int>  $zoneSeats  sellable seats per zone on the chosen seat map
     */
    private function syncTicketTypes(Event $event, array $rows, array $zoneSeats): void
    {
        $existing = $event->ticketTypes()->get()->keyBy('id');
        $kept = [];

        foreach (array_values($rows) as $order => $row) {
            $type = isset($row['id']) ? $existing->get($row['id']) : null;
            $isSeated = (bool) ($row['is_seated'] ?? false) && $zoneSeats !== [];
            $zone = $isSeated ? ($row['price_zone'] ?? null) : null;

            $attributes = [
                'name' => $row['name'],
                'description' => $row['description'] ?? null,
                'price' => (int) $row['price'],
                'quantity' => $isSeated ? ($zoneSeats[$zone] ?? 0) : (int) $row['quantity'],
                'min_per_order' => (int) $row['min_per_order'],
                'max_per_order' => (int) $row['max_per_order'],
                'sales_start_at' => LocalTime::fromInput($row['sales_start_at'] ?? null),
                'sales_end_at' => LocalTime::fromInput($row['sales_end_at'] ?? null),
                'is_seated' => $isSeated,
                'price_zone' => $zone,
                'is_hidden' => (bool) ($row['is_hidden'] ?? false),
                'sort_order' => $order,
            ];

            if ($type?->quantity_sold > 0) {
                if ($attributes['price'] !== $type->price) {
                    throw ValidationException::withMessages(["ticket_types.{$order}.price" => __('The price of :name cannot change after tickets are sold.', ['name' => $type->name])]);
                }

                if ($attributes['quantity'] < $type->quantity_sold) {
                    throw ValidationException::withMessages(["ticket_types.{$order}.quantity" => __(':count :name tickets are already sold.', ['count' => $type->quantity_sold, 'name' => $type->name])]);
                }
            }

            $type ? $type->update($attributes) : $type = $event->ticketTypes()->create($attributes);
            $kept[] = $type->id;
        }

        $removed = $existing->except($kept);

        if ($removed->contains(fn (TicketType $type) => $type->quantity_sold > 0)) {
            throw ValidationException::withMessages(['ticket_types' => __('Ticket types with sales cannot be removed. Set their quantity to what is sold instead.')]);
        }

        $event->ticketTypes()->whereKey($removed->modelKeys())->delete();
    }

    /**
     * @param  array<int, array<string, mixed>>  $rows
     */
    private function syncPromoCodes(Event $event, array $rows): void
    {
        $existing = $event->promoCodes()->get()->keyBy('id');
        $kept = [];

        foreach ($rows as $row) {
            $attributes = [
                'code' => strtoupper($row['code']),
                'discount_type' => $row['discount_type'],
                'discount_value' => (int) $row['discount_value'],
                'max_uses' => $row['max_uses'] ?? null,
                'ends_at' => LocalTime::fromInput($row['ends_at'] ?? null),
                'is_active' => (bool) ($row['is_active'] ?? true),
            ];

            $code = isset($row['id']) ? $existing->get($row['id']) : null;
            $code ? $code->update($attributes) : $code = $event->promoCodes()->create($attributes);
            $kept[] = $code->id;
        }

        $event->promoCodes()->whereKey($existing->except($kept)->modelKeys())->delete();
    }

    /**
     * @param  array<int, array<string, mixed>>  $rows
     */
    private function syncQuestions(Event $event, array $rows): void
    {
        $existing = $event->questions()->get()->keyBy('id');
        $kept = [];

        foreach (array_values($rows) as $order => $row) {
            $attributes = [
                'label' => $row['label'],
                'type' => $row['type'],
                'options' => $row['type'] === 'select' ? array_values(array_filter($row['options'] ?? [])) : null,
                'is_required' => (bool) ($row['is_required'] ?? false),
                'per_attendee' => (bool) ($row['per_attendee'] ?? false),
                'sort_order' => $order,
            ];

            $question = isset($row['id']) ? $existing->get($row['id']) : null;
            $question ? $question->update($attributes) : $question = $event->questions()->create($attributes);
            $kept[] = $question->id;
        }

        $event->questions()->whereKey($existing->except($kept)->modelKeys())->delete();
    }

    /**
     * Seated events on plans without seat maps pay for the seat-map add-on.
     */
    private function syncRequiredAddons(Event $event): void
    {
        $plan = $event->sellingPlan();
        $inPlan = fn (string $feature) => (bool) $plan?->hasFeature($feature) || (bool) $plan?->hasFeature('everything_in_pro');

        $this->syncRequiredAddon($event, 'seat-map', $event->seat_map_id !== null && ! $inPlan('seat_maps'));
        $this->syncRequiredAddon($event, 'waiting-room', $event->waiting_room && ! $inPlan('waiting_room'));
    }

    /**
     * Attach a paid add-on the event's settings need, or drop it when they no longer do.
     */
    private function syncRequiredAddon(Event $event, string $slug, bool $needed): void
    {
        $addon = Addon::where('slug', $slug)->first();

        if ($addon === null) {
            return;
        }

        if ($needed) {
            $event->addons()->syncWithoutDetaching([$addon->id => ['quantity' => 1, 'unit_price' => $addon->price, 'total' => $addon->price]]);
        } else {
            $event->addons()->detach($addon->id);
        }
    }

    private function authorizeEvent(Request $request, Event $event, string $ability = 'update'): void
    {
        abort_unless($event->organization_id === $this->organization($request)->id, 404);
        Gate::authorize($ability, $event);

        if ($ability === 'update' && in_array($event->status, [EventStatus::Cancelled, EventStatus::Ended], true) && ! $request->routeIs('organizer.events.duplicate')) {
            abort(409, __('Cancelled and past events cannot be changed.'));
        }
    }

    private function organization(Request $request): Organization
    {
        return $request->attributes->get('organization');
    }
}
