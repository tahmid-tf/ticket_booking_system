<?php

namespace App\Http\Controllers;

use App\Enums\EventStatus;
use App\Enums\EventVisibility;
use App\Http\Resources\EventCardResource;
use App\Models\Event;
use App\Models\EventSession;
use App\Models\TicketType;
use App\Models\User;
use App\Support\Access\WaitingRoom;
use App\Support\Discovery\EventCatalog;
use App\Support\Events\EventPricing;
use App\Support\Seo\PageMeta;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Inertia\Inertia;
use Inertia\Response;

/**
 * Public browse/search and event pages.
 */
class EventController extends Controller
{
    public function __construct(private EventCatalog $catalog, private EventPricing $pricing) {}

    /**
     * Use the validated filters for both the page heading and the event results as the
     * visitor scrolls.
     */
    public function index(Request $request): Response
    {
        $filters = $request->validate([
            'q' => ['nullable', 'string', 'max:100'],
            'city' => ['nullable', 'string', 'max:60'],
            'category' => ['nullable', 'string', 'max:60'],
            'when' => ['nullable', Rule::in(['today', 'weekend', 'week', 'month'])],
            'from' => ['nullable', 'date_format:Y-m-d'],
            'to' => ['nullable', 'date_format:Y-m-d', 'after_or_equal:from'],
            'price' => ['nullable', Rule::in(['free', '500', '1500', '3000'])],
            'online' => ['nullable', 'boolean'],
        ]);

        $options = $this->catalog->filterOptions();
        $heading = $this->heading($filters, $options);

        return Inertia::render('events/index', [
            'filters' => (object) array_filter($filters, fn ($value) => $value !== null && $value !== ''),
            'events' => Inertia::scroll(fn () => EventCardResource::collection($this->catalog->search($filters))),
        ] + $options)->withViewData('meta', PageMeta::make(
            $heading.' · '.config('brand.name'),
            __('Find concerts, comedy, festivals, workshops and more. All-in prices, instant tickets.'),
            index: empty($filters['q']) && empty($filters['from']) && empty($filters['price']),
            url: route('events.index', array_filter(['city' => $filters['city'] ?? null, 'category' => $filters['category'] ?? null])),
        ));
    }

    /**
     * Check visibility before loading the listing. Show the ticket types offered to buyers
     * with prices that include any fees they pay.
     */
    public function show(Request $request, Event $event, WaitingRoom $waitingRoom): Response
    {
        $viewer = $request->user();
        abort_unless($this->canView($event, $viewer), 404);

        $event->load([
            'venue', 'city', 'category', 'plan.commissionTiers', 'media',
            'organization' => fn ($query) => $query->withCount(['followers', 'events as public_events_count' => fn ($query) => $query->published()]),
            'sessions' => fn ($query) => $query->orderBy('starts_at'),
            'ticketTypes' => fn ($query) => $query->offered()->orderBy('sort_order'),
        ]);

        $prices = $this->pricing->buyerPrices($event);
        $onSale = $event->isOnSale();
        $locale = app()->getLocale();
        $cover = $event->coverImages();
        $description = EventCatalog::metaDescription($event);

        return Inertia::render('events/show', [
            'event' => [
                'ulid' => $event->ulid,
                'slug' => $event->slug,
                'title' => $event->title,
                'summary' => $event->summary,
                'description' => $event->description,
                'lineup' => $event->lineup ?? [],
                'tags' => $event->tags ?? [],
                'status' => $event->status->value,
                'starts_at' => $event->starts_at?->toIso8601String(),
                'ends_at' => $event->ends_at?->toIso8601String(),
                'doors_at' => $event->doors_at?->toIso8601String(),
                'sessions' => $event->sessions->map(fn (EventSession $session) => ['name' => $session->name, 'starts_at' => $session->starts_at->toIso8601String(), 'ends_at' => $session->ends_at?->toIso8601String()]),
                'is_online' => $event->is_online,
                'venue' => $event->venue ? [
                    'name' => $event->venue->name,
                    'address' => $event->venue->address,
                    'latitude' => $event->venue->latitude,
                    'longitude' => $event->venue->longitude,
                ] : null,
                'city' => $event->city ? ['slug' => $event->city->slug, 'name' => $event->city->localizedName($locale)] : null,
                'category' => $event->category ? ['slug' => $event->category->slug, 'name' => $event->category->localizedName($locale), 'hue' => (int) $event->category->hue] : null,
                'organizer' => [
                    'name' => $event->organization->name,
                    'slug' => $event->organization->slug,
                    'logo_url' => $event->organization->logoUrl(),
                    'verified' => $event->organization->isVerified(),
                    'events_count' => $event->organization->public_events_count,
                    'followers_count' => $event->organization->followers_count,
                    'is_following' => $viewer !== null && $event->organization->followers()->whereKey($viewer->id)->exists(),
                ],
                'cover' => $cover,
                'is_on_sale' => $onSale,
                'waiting_room' => $waitingRoom->isActive($event) ? ['admitted' => $waitingRoom->admits($event, $request)] : null,
                'max_per_buyer' => $event->max_per_buyer,
                // Hide the sales start time while a cancellation request is under review.
                'sales_start_at' => $event->cancellation_requested_at === null ? $event->sales_start_at?->toIso8601String() : null,
                'is_seated' => $event->ticketTypes->contains('is_seated', true),
                'cancellation_reason' => $event->status === EventStatus::Cancelled ? $event->cancellation_reason : null,
                'ticket_types' => $event->ticketTypes->map(fn (TicketType $type) => [
                    'id' => $type->id,
                    'name' => $type->name,
                    'description' => $type->description,
                    'buyer_price' => $prices[$type->id] ?? $type->price,
                    'remaining' => $type->remaining(),
                    'min_per_order' => $type->min_per_order,
                    'max_per_order' => $type->max_per_order,
                    'sold_out' => $type->isSoldOut(),
                    'is_seated' => $type->is_seated,
                    'on_sale' => $onSale && ($type->sales_start_at === null || $type->sales_start_at->isPast()) && ($type->sales_end_at === null || $type->sales_end_at->isFuture()),
                    'sales_start_at' => $type->sales_start_at?->toIso8601String(),
                ]),
            ],
            'isPreview' => $event->status !== EventStatus::Published && in_array($event->status, [EventStatus::Draft, EventStatus::InReview], true),
            'related' => $this->catalog->cards(
                $this->catalog->listed()->whereKeyNot($event->id)
                    ->where(fn ($query) => $query->where('category_id', $event->category_id)->orWhere('city_id', $event->city_id))
                    ->orderBy('starts_at')->limit(4)->get(),
            ),
        ])->withViewData('meta', PageMeta::make(
            $event->title.' · '.config('brand.name'),
            $description,
            image: $cover['card_2x'] ?? null,
            type: 'event',
            index: $event->status === EventStatus::Published && $event->visibility === EventVisibility::Public,
            jsonLd: $this->jsonLd($event, $prices, $description, $cover['original'] ?? null),
            url: route('events.show', $event),
        ));
    }

    /**
     * Published, ended and cancelled events are public unless private; drafts
     * and private events are visible to the organizer's team and reviewers only.
     */
    private function canView(Event $event, ?User $viewer): bool
    {
        $isTeam = $viewer !== null && ($viewer->belongsToOrganization($event->organization) || $viewer->hasAnyRole(['super_admin', 'admin', 'support']));
        $isPublicStatus = in_array($event->status, [EventStatus::Published, EventStatus::Ended, EventStatus::Cancelled], true);

        return $isTeam || ($isPublicStatus && $event->visibility !== EventVisibility::Private);
    }

    /**
     * schema.org Event for rich results.
     *
     * @param  array<int, int>  $prices
     * @return array<string, mixed>
     */
    private function jsonLd(Event $event, array $prices, string $description, ?string $image): array
    {
        $status = match ($event->status) {
            EventStatus::Cancelled => 'https://schema.org/EventCancelled',
            default => 'https://schema.org/EventScheduled',
        };

        $location = $event->is_online
            ? ['@type' => 'VirtualLocation', 'url' => route('events.show', $event)]
            : array_filter([
                '@type' => 'Place',
                'name' => $event->venue?->name,
                'address' => array_filter([
                    '@type' => 'PostalAddress',
                    'streetAddress' => $event->venue?->address,
                    'addressLocality' => $event->city?->name,
                    'addressCountry' => 'BD',
                ]),
                'geo' => $event->venue?->latitude ? ['@type' => 'GeoCoordinates', 'latitude' => $event->venue->latitude, 'longitude' => $event->venue->longitude] : null,
            ]);

        return array_filter([
            '@context' => 'https://schema.org',
            '@type' => 'Event',
            'name' => $event->title,
            'description' => $description,
            'startDate' => $event->starts_at?->toIso8601String(),
            'endDate' => $event->ends_at?->toIso8601String(),
            'eventStatus' => $status,
            'eventAttendanceMode' => $event->is_online ? 'https://schema.org/OnlineEventAttendanceMode' : 'https://schema.org/OfflineEventAttendanceMode',
            'location' => $location,
            'image' => $image ? [$image] : null,
            'organizer' => ['@type' => 'Organization', 'name' => $event->organization->name, 'url' => route('organizers.show', $event->organization)],
            'offers' => $event->ticketTypes->map(fn (TicketType $type) => [
                '@type' => 'Offer',
                'name' => $type->name,
                'price' => number_format(($prices[$type->id] ?? $type->price) / 100, 2, '.', ''),
                'priceCurrency' => 'BDT',
                'availability' => $type->isSoldOut() ? 'https://schema.org/SoldOut' : 'https://schema.org/InStock',
                'url' => route('events.show', $event),
                'validFrom' => ($type->sales_start_at ?? $event->sales_start_at ?? $event->published_at)?->toIso8601String(),
            ])->values()->all(),
        ], fn ($value) => $value !== null && $value !== []);
    }

    /**
     * @param  array<string, mixed>  $filters
     * @param  array{cities: list<array<string, mixed>>, categories: list<array<string, mixed>>}  $options
     */
    private function heading(array $filters, array $options): string
    {
        $category = collect($options['categories'])->firstWhere('slug', $filters['category'] ?? null)['name'] ?? null;
        $city = collect($options['cities'])->firstWhere('slug', $filters['city'] ?? null)['name'] ?? null;

        return match (true) {
            $category && $city => __(':category in :city', ['category' => $category, 'city' => $city]),
            $city !== null => __('Events in :city', ['city' => $city]),
            $category !== null => $category,
            default => __('Browse events'),
        };
    }
}
