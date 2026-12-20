<?php

namespace App\Support\Discovery;

use App\Models\Category;
use App\Models\City;
use App\Models\Event;
use App\Models\TicketType;
use App\Support\Events\EventPricing;
use App\Support\Events\LocalTime;
use App\Support\RichText;
use Carbon\CarbonImmutable;
use Illuminate\Contracts\Pagination\CursorPaginator;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Cache;

/**
 * Public event discovery: the home feed, search and event cards.
 *
 * Hot results are cached for a few minutes under a catalog version that is
 * bumped whenever an event or its tickets change, so edits show up at once.
 */
class EventCatalog
{
    public const PER_PAGE = 12;

    private const TTL = 300;

    private const VERSION_KEY = 'catalog:version';

    public function __construct(private EventPricing $pricing) {}

    /**
     * Invalidate every cached catalog result.
     */
    public static function flush(): void
    {
        Cache::forever(self::VERSION_KEY, (string) microtime(true));
    }

    /**
     * Listed events: published, public and not yet started.
     *
     * @return Builder<Event>
     */
    public function listed(): Builder
    {
        return Event::query()
            ->published()
            ->where('starts_at', '>', now())
            ->with([
                'venue:id,name,city_id',
                'city:id,slug,name,name_bn',
                'category:id,slug,name,name_bn,hue',
                'organization:id,slug,name,kyc_status',
                'plan.commissionTiers',
                'media',
                'ticketTypes' => fn ($query) => $query->offered()->orderBy('sort_order'),
            ]);
    }

    /**
     * Cache the home sections together for each city selection. The nearby section uses the
     * selected city while featured events can come from anywhere.
     *
     * @return array<string, mixed>
     */
    public function homeFeed(?City $city): array
    {
        return $this->remember('home:'.($city?->id ?? 'all'), function () use ($city) {
            [$weekendStart, $weekendEnd] = self::weekend();

            $sections = [
                'featured' => $this->listed()->where('is_featured', true)->orderBy('starts_at')->limit(8)->get(),
                'this_weekend' => $this->listed()->whereBetween('starts_at', [$weekendStart, $weekendEnd])->orderBy('starts_at')->limit(8)->get(),
                'near_you' => $city ? $this->listed()->inCity($city)->orderBy('starts_at')->limit(8)->get() : collect(),
                'trending' => $this->trending(8),
            ];

            return array_map(fn (Collection $events) => $this->cards($events), $sections) + [
                'categories' => $this->categoryCounts(),
            ];
        });
    }

    /**
     * Events selling fastest: tickets issued in the last 7 days, then total sold.
     *
     * @return Collection<int, Event>
     */
    public function trending(int $limit): Collection
    {
        return $this->listed()
            ->withCount(['tickets as recent_sales' => fn ($query) => $query->where('created_at', '>=', now()->subDays(7))])
            ->withSum('ticketTypes as sold_total', 'quantity_sold')
            ->orderByDesc('recent_sales')
            ->orderByDesc('sold_total')
            ->orderBy('starts_at')
            ->limit($limit)
            ->get();
    }

    /**
     * Search with filters, cursor-paginated by start time.
     *
     * @param  array{q?: string|null, city?: string|null, category?: string|null, when?: string|null, from?: string|null, to?: string|null, price?: string|null, online?: bool|null}  $filters
     * @return CursorPaginator<int, Event>
     */
    public function search(array $filters): CursorPaginator
    {
        $query = $this->listed();
        $term = trim((string) ($filters['q'] ?? ''));

        if ($term !== '') {
            $query->where(function (Builder $query) use ($term) {
                // Letters and digits only, so boolean-mode operators in the input never reach MySQL.
                $words = collect(preg_split('/[^\p{L}\p{N}]+/u', $term, -1, PREG_SPLIT_NO_EMPTY))->filter(fn (string $word) => mb_strlen($word) >= 3);

                if ($words->isNotEmpty()) {
                    $query->whereFullText(['title', 'description'], $words->map(fn (string $word) => "+{$word}*")->implode(' '), ['mode' => 'boolean']);
                }

                $query->orWhere('title', 'like', '%'.addcslashes($term, '%_\\').'%')
                    ->orWhereHas('organization', fn (Builder $query) => $query->where('name', 'like', '%'.addcslashes($term, '%_\\').'%'))
                    ->orWhereHas('venue', fn (Builder $query) => $query->where('name', 'like', '%'.addcslashes($term, '%_\\').'%'));
            });
        }

        if (! empty($filters['city'])) {
            $query->whereHas('city', fn (Builder $query) => $query->where('slug', $filters['city']));
        }

        if (! empty($filters['category'])) {
            $query->whereHas('category', fn (Builder $query) => $query->where('slug', $filters['category']));
        }

        if (! empty($filters['online'])) {
            $query->where('is_online', true);
        }

        [$from, $to] = self::window($filters);

        if ($from !== null) {
            $query->where('starts_at', '>=', $from);
        }

        if ($to !== null) {
            $query->where('starts_at', '<=', $to);
        }

        $price = $filters['price'] ?? null;

        if ($price === 'free') {
            $query->whereHas('ticketTypes', fn (Builder $query) => $query->offered()->where('price', 0));
        } elseif (is_numeric($price)) {
            $query->whereHas('ticketTypes', fn (Builder $query) => $query->offered()->where('price', '<=', (int) $price * 100));
        }

        return $query->orderBy('starts_at')->orderBy('id')
            ->cursorPaginate(self::PER_PAGE)
            ->withQueryString();
    }

    /**
     * @param  iterable<Event>  $events
     * @return list<array<string, mixed>>
     */
    public function cards(iterable $events): array
    {
        return collect($events)->map(fn (Event $event) => $this->card($event))->values()->all();
    }

    /**
     * What an event card shows. Prices are the all-in buyer price.
     *
     * @return array<string, mixed>
     */
    public function card(Event $event): array
    {
        $locale = app()->getLocale();
        $types = $event->ticketTypes;
        $prices = $this->pricing->buyerPrices($event);
        $available = $types->filter(fn (TicketType $type) => ! $type->isSoldOut());
        $quantity = $types->sum('quantity');
        $sold = $types->sum('quantity_sold');

        return [
            'ulid' => $event->ulid,
            'slug' => $event->slug,
            'title' => $event->title,
            'starts_at' => $event->starts_at?->toIso8601String(),
            'ends_at' => $event->ends_at?->toIso8601String(),
            'venue' => $event->is_online ? null : $event->venue?->name,
            'city' => $event->city ? ['slug' => $event->city->slug, 'name' => $event->city->localizedName($locale)] : null,
            'is_online' => $event->is_online,
            'category' => $event->category ? ['slug' => $event->category->slug, 'name' => $event->category->localizedName($locale), 'hue' => $event->category->hue] : null,
            'organizer' => ['name' => $event->organization->name, 'slug' => $event->organization->slug, 'verified' => $event->organization->isVerified()],
            'cover' => $event->coverImages(),
            'min_price' => $available->isNotEmpty() ? $available->map(fn (TicketType $type) => $prices[$type->id] ?? $type->price)->min() : null,
            'sold_out' => $types->isNotEmpty() && $available->isEmpty(),
            'selling_fast' => $quantity > 0 && $sold / $quantity >= 0.7 && $available->isNotEmpty(),
            'is_seated' => $types->contains('is_seated', true),
        ];
    }

    /**
     * @return list<array{slug: string, name: string, hue: int, count: int}>
     */
    public function categoryCounts(): array
    {
        $counts = Event::query()->published()->where('starts_at', '>', now())
            ->selectRaw('category_id, count(*) as total')->groupBy('category_id')->pluck('total', 'category_id');

        return Category::active()->get()->map(fn (Category $category) => [
            'slug' => $category->slug,
            'name' => $category->localizedName(app()->getLocale()),
            'hue' => (int) $category->hue,
            'count' => (int) ($counts[$category->id] ?? 0),
        ])->values()->all();
    }

    /**
     * Cities and categories for search controls.
     *
     * @return array{cities: list<array<string, mixed>>, categories: list<array<string, mixed>>}
     */
    public function filterOptions(): array
    {
        return $this->remember('options', fn () => [
            'cities' => City::active()->get()->map(fn (City $city) => [
                'slug' => $city->slug,
                'name' => $city->localizedName(app()->getLocale()),
                'latitude' => $city->latitude,
                'longitude' => $city->longitude,
            ])->values()->all(),
            'categories' => Category::active()->get()->map(fn (Category $category) => [
                'slug' => $category->slug,
                'name' => $category->localizedName(app()->getLocale()),
                'hue' => (int) $category->hue,
            ])->values()->all(),
        ]);
    }

    /**
     * Upcoming Friday–Saturday weekend in Bangladesh (or the rest of it, if it has begun).
     *
     * @return array{CarbonImmutable, CarbonImmutable}
     */
    public static function weekend(): array
    {
        $now = CarbonImmutable::now(config('brand.display_timezone'));
        $friday = $now->isFriday() || $now->isSaturday() ? $now->startOfWeek(CarbonImmutable::FRIDAY) : $now->next(CarbonImmutable::FRIDAY);
        $start = $now->isFriday() || $now->isSaturday() ? $now : $friday->startOfDay();

        return [$start->utc(), $friday->addDay()->endOfDay()->utc()];
    }

    /**
     * Interpret date filters in the site's display time zone before converting the
     * boundaries to UTC for the event query.
     *
     * @param  array<string, mixed>  $filters
     * @return array{CarbonImmutable|null, CarbonImmutable|null}
     */
    private static function window(array $filters): array
    {
        $now = CarbonImmutable::now(config('brand.display_timezone'));

        return match ($filters['when'] ?? null) {
            'today' => [null, $now->endOfDay()->utc()],
            'weekend' => self::weekend(),
            'week' => [null, $now->addDays(7)->endOfDay()->utc()],
            'month' => [null, $now->addDays(31)->endOfDay()->utc()],
            default => [
                LocalTime::fromInput(filled($filters['from'] ?? null) ? $filters['from'].'T00:00' : null),
                LocalTime::fromInput(filled($filters['to'] ?? null) ? $filters['to'].'T23:59' : null),
            ],
        };
    }

    /**
     * Include the language and catalog version in each cache key. A version change lets
     * every listing refresh without enumerating all filter combinations.
     *
     * @template T
     *
     * @param  callable(): T  $callback
     * @return T
     */
    private function remember(string $key, callable $callback): mixed
    {
        $version = Cache::rememberForever(self::VERSION_KEY, fn () => (string) microtime(true));

        return Cache::remember("catalog:{$version}:".app()->getLocale().":{$key}", self::TTL, $callback);
    }

    /**
     * Plain-text description for meta tags.
     */
    public static function metaDescription(Event $event): string
    {
        return mb_strimwidth($event->summary ?: RichText::toText($event->description), 0, 160, '…');
    }
}
