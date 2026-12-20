<?php

namespace App\Models;

use App\Enums\EventStatus;
use App\Enums\EventVisibility;
use App\Enums\FeeMode;
use App\Enums\TransferPolicy;
use App\Models\Concerns\HasPublicUlid;
use App\Support\Discovery\EventCatalog;
use Carbon\CarbonInterface;
use Database\Factories\EventFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Hidden;
use Illuminate\Database\Eloquent\Attributes\Scope;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;
use Illuminate\Database\Eloquent\SoftDeletes;
use Illuminate\Support\Str;
use Spatie\MediaLibrary\HasMedia;
use Spatie\MediaLibrary\InteractsWithMedia;
use Spatie\MediaLibrary\MediaCollections\Models\Media;

/**
 * Bring together an event's schedule, ticket types and sale rules. EventPublisher manages
 * publication and Inventory reserves tickets during checkout.
 */
#[Fillable([
    'organization_id', 'category_id', 'city_id', 'venue_id', 'seat_map_id', 'plan_id',
    'slug', 'title', 'summary', 'description', 'lineup', 'tags',
    'status', 'visibility', 'is_online', 'is_featured',
    'starts_at', 'ends_at', 'doors_at', 'timezone', 'sales_start_at', 'sales_end_at',
    'fee_mode', 'fee_snapshot', 'capacity', 'requires_phone_otp', 'requires_attendee_names',
    'max_per_buyer', 'waiting_room', 'waiting_room_rate', 'requires_id_check', 'transfer_policy', 'rotating_qr',
    'published_at', 'submitted_at', 'cancelled_at', 'cancellation_requested_at', 'cancellation_reason', 'review_notes',
])]
#[Hidden(['ticket_secret'])]
class Event extends Model implements HasMedia
{
    /** @use HasFactory<EventFactory> */
    use HasFactory, HasPublicUlid, InteractsWithMedia, SoftDeletes;

    /**
     * Column defaults, so fresh models match the database before a refresh.
     *
     * @var array<string, mixed>
     */
    protected $attributes = [
        'waiting_room' => false,
        'waiting_room_rate' => 200,
        'requires_id_check' => false,
        'transfer_policy' => 'allowed',
        'rotating_qr' => false,
    ];

    /**
     * Give each new event its own ticket signing secret. Refresh cached listings when the
     * event changes or is removed.
     */
    protected static function booted(): void
    {
        static::creating(function (Event $event) {
            $event->ticket_secret ??= Str::random(64);
        });

        static::saved(fn () => EventCatalog::flush());
        static::deleted(fn () => EventCatalog::flush());
    }

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'ticket_secret' => 'encrypted',
            'status' => EventStatus::class,
            'visibility' => EventVisibility::class,
            'fee_mode' => FeeMode::class,
            'lineup' => 'array',
            'tags' => 'array',
            'fee_snapshot' => 'array',
            'is_online' => 'boolean',
            'is_featured' => 'boolean',
            'requires_phone_otp' => 'boolean',
            'requires_attendee_names' => 'boolean',
            'max_per_buyer' => 'integer',
            'waiting_room' => 'boolean',
            'waiting_room_rate' => 'integer',
            'requires_id_check' => 'boolean',
            'transfer_policy' => TransferPolicy::class,
            'rotating_qr' => 'boolean',
            'capacity' => 'integer',
            'starts_at' => 'datetime',
            'ends_at' => 'datetime',
            'doors_at' => 'datetime',
            'sales_start_at' => 'datetime',
            'sales_end_at' => 'datetime',
            'published_at' => 'datetime',
            'submitted_at' => 'datetime',
            'cancelled_at' => 'datetime',
            'cancellation_requested_at' => 'datetime',
        ];
    }

    public function getRouteKeyName(): string
    {
        return 'slug';
    }

    /**
     * @return BelongsTo<Organization, $this>
     */
    public function organization(): BelongsTo
    {
        return $this->belongsTo(Organization::class);
    }

    /**
     * @return BelongsTo<Category, $this>
     */
    public function category(): BelongsTo
    {
        return $this->belongsTo(Category::class);
    }

    /**
     * @return BelongsTo<City, $this>
     */
    public function city(): BelongsTo
    {
        return $this->belongsTo(City::class);
    }

    /**
     * @return BelongsTo<Venue, $this>
     */
    public function venue(): BelongsTo
    {
        return $this->belongsTo(Venue::class);
    }

    /**
     * @return BelongsTo<SeatMap, $this>
     */
    public function seatMap(): BelongsTo
    {
        return $this->belongsTo(SeatMap::class);
    }

    /**
     * @return BelongsTo<Plan, $this>
     */
    public function plan(): BelongsTo
    {
        return $this->belongsTo(Plan::class);
    }

    /**
     * @return HasMany<WaitingRoomEntry, $this>
     */
    public function waitingRoomEntries(): HasMany
    {
        return $this->hasMany(WaitingRoomEntry::class);
    }

    /**
     * @return HasMany<TicketDeletion, $this>
     */
    public function ticketDeletions(): HasMany
    {
        return $this->hasMany(TicketDeletion::class);
    }

    /**
     * @return HasMany<EventSession, $this>
     */
    public function sessions(): HasMany
    {
        return $this->hasMany(EventSession::class)->orderBy('starts_at');
    }

    /**
     * The plan whose rates apply: pay-per-event if this event is on it, otherwise the
     * organization's current plan.
     */
    public function sellingPlan(): ?Plan
    {
        return $this->plan?->per_event_price !== null ? $this->plan : ($this->organization->currentPlan() ?? $this->plan);
    }

    /**
     * @return HasMany<TicketType, $this>
     */
    public function ticketTypes(): HasMany
    {
        return $this->hasMany(TicketType::class)->orderBy('sort_order');
    }

    /**
     * @return HasMany<PromoCode, $this>
     */
    public function promoCodes(): HasMany
    {
        return $this->hasMany(PromoCode::class);
    }

    /**
     * @return HasMany<EventQuestion, $this>
     */
    public function questions(): HasMany
    {
        return $this->hasMany(EventQuestion::class)->orderBy('sort_order');
    }

    /**
     * Keep the quantity and agreed price on the event so the cost can be read even after
     * the add-on's catalog price changes.
     *
     * @return BelongsToMany<Addon, $this>
     */
    public function addons(): BelongsToMany
    {
        return $this->belongsToMany(Addon::class, 'event_addons')
            ->withPivot('quantity', 'unit_price', 'total')
            ->withTimestamps();
    }

    /**
     * @return HasMany<Order, $this>
     */
    public function orders(): HasMany
    {
        return $this->hasMany(Order::class);
    }

    /**
     * @return HasMany<Payout, $this>
     */
    public function payouts(): HasMany
    {
        return $this->hasMany(Payout::class);
    }

    /**
     * @return HasOne<Payout, $this>
     */
    public function latestPayout(): HasOne
    {
        return $this->hasOne(Payout::class)->latestOfMany();
    }

    /**
     * @return HasMany<Ticket, $this>
     */
    public function tickets(): HasMany
    {
        return $this->hasMany(Ticket::class);
    }

    /**
     * @return HasMany<ScanLog, $this>
     */
    public function scanLogs(): HasMany
    {
        return $this->hasMany(ScanLog::class);
    }

    /**
     * Scanner staff assigned to work this event's gate.
     *
     * @return BelongsToMany<User, $this>
     */
    public function scanners(): BelongsToMany
    {
        return $this->belongsToMany(User::class, 'event_scanner')->withTimestamps();
    }

    /**
     * @return HasMany<Gate, $this>
     */
    public function gates(): HasMany
    {
        return $this->hasMany(Gate::class);
    }

    public function registerMediaCollections(): void
    {
        $this->addMediaCollection('cover')
            ->useDisk('public')
            ->singleFile()
            ->acceptsMimeTypes(['image/jpeg', 'image/png', 'image/webp']);
    }

    /**
     * Responsive cover sizes: cards (480/800 wide) and the event page (1600).
     * WebP everywhere; AVIF for the large hero where the savings matter most.
     */
    public function registerMediaConversions(?Media $media = null): void
    {
        foreach (['card' => 480, 'card_2x' => 800, 'hero' => 1600] as $name => $width) {
            $this->addMediaConversion($name)->performOnCollections('cover')->width($width)->format('webp')->quality(80)->nonQueued();
        }

        $this->addMediaConversion('hero_avif')->performOnCollections('cover')->width(1600)->format('avif')->quality(60)->nonQueued();
    }

    /**
     * Cover URLs for <picture>/srcset, or null when there is no cover.
     *
     * @return array{original: string, card: string, card_2x: string, hero: string, hero_avif: string|null}|null
     */
    public function coverImages(): ?array
    {
        $media = $this->getFirstMedia('cover');

        if ($media === null) {
            return null;
        }

        $url = fn (string $conversion) => $media->hasGeneratedConversion($conversion) ? $media->getUrl($conversion) : $media->getUrl();

        return [
            'original' => $media->getUrl(),
            'card' => $url('card'),
            'card_2x' => $url('card_2x'),
            'hero' => $url('hero'),
            'hero_avif' => $media->hasGeneratedConversion('hero_avif') ? $media->getUrl('hero_avif') : null,
        ];
    }

    public function coverUrl(): ?string
    {
        return $this->getFirstMediaUrl('cover') ?: null;
    }

    public function isDraft(): bool
    {
        return $this->status === EventStatus::Draft;
    }

    /**
     * Whether buyers can still be affected by changes (in review or live).
     */
    public function isLive(): bool
    {
        return in_array($this->status, [EventStatus::InReview, EventStatus::Published], true);
    }

    /**
     * Over once its end time has passed. Without an end time, it runs until the end of its start day.
     */
    public function hasEnded(?CarbonInterface $at = null): bool
    {
        if ($this->status === EventStatus::Ended) {
            return true;
        }

        $endsAt = $this->ends_at ?? $this->starts_at?->timezone(config('brand.display_timezone'))->endOfDay();

        return $endsAt !== null && ($at ?? now())->greaterThan($endsAt);
    }

    public function hasSales(): bool
    {
        return $this->ticketTypes()->where('quantity_sold', '>', 0)->exists();
    }

    /**
     * Names on tickets are needed when asked for, and always with ID checks.
     */
    public function needsAttendeeNames(): bool
    {
        return $this->requires_attendee_names || $this->requires_id_check;
    }

    /**
     * Organizers can add custom entries until the event ends, so a multi-day
     * event still takes them while it is running.
     */
    public function acceptsCustomEntries(?CarbonInterface $at = null): bool
    {
        return $this->status === EventStatus::Published
            && $this->cancellation_requested_at === null
            && $this->starts_at !== null
            && ! $this->hasEnded($at);
    }

    /**
     * The organizer can ask to cancel until the event is over.
     */
    public function canBeCancelled(): bool
    {
        return $this->status === EventStatus::Published && $this->cancellation_requested_at === null && ! $this->hasEnded();
    }

    /**
     * Sales can open exactly at the configured start time. They stop at the sales deadline,
     * when the event begins, or while a cancellation is under review.
     */
    public function isOnSale(?CarbonInterface $at = null): bool
    {
        $at ??= now();

        return $this->status === EventStatus::Published
            && $this->cancellation_requested_at === null
            && $this->starts_at->isAfter($at)
            && ($this->sales_start_at === null || $this->sales_start_at->lte($at))
            && ($this->sales_end_at === null || $this->sales_end_at->gt($at));
    }

    /**
     * Finished events whose money can be paid out: hasEnded() as a query.
     * Events cancelled, or waiting for an admin to confirm that, are left out:
     * their money goes out with the cancellation.
     *
     * @param  Builder<Event>  $query
     */
    #[Scope]
    protected function payable(Builder $query): void
    {
        $query->whereNull('events.cancellation_requested_at')->where(fn (Builder $query) => $query
            ->where('events.status', EventStatus::Ended)
            ->orWhere(fn (Builder $query) => $query
                ->where('events.status', EventStatus::Published)
                ->where(fn (Builder $query) => $query
                    ->where('events.ends_at', '<', now())
                    ->orWhere(fn (Builder $query) => $query
                        ->whereNull('events.ends_at')
                        ->where('events.starts_at', '<', now(config('brand.display_timezone'))->startOfDay()->utc())))));
    }

    /**
     * Check the actual end time as well as status. The scheduled task may still be waiting
     * to mark a finished event as ended.
     */
    public function isPayable(): bool
    {
        return $this->cancellation_requested_at === null && in_array($this->status, [EventStatus::Published, EventStatus::Ended], true) && $this->hasEnded();
    }

    /**
     * Published, publicly listed events.
     *
     * @param  Builder<self>  $query
     */
    #[Scope]
    protected function published(Builder $query): void
    {
        $query->where('status', EventStatus::Published)->where('visibility', EventVisibility::Public);
    }

    /**
     * @param  Builder<self>  $query
     */
    #[Scope]
    protected function upcoming(Builder $query): void
    {
        $query->where('starts_at', '>', now())->orderBy('starts_at');
    }

    /**
     * @param  Builder<self>  $query
     */
    #[Scope]
    protected function inCity(Builder $query, City|int $city): void
    {
        $query->where('city_id', $city instanceof City ? $city->id : $city);
    }

    /**
     * @param  Builder<self>  $query
     */
    #[Scope]
    protected function inCategory(Builder $query, Category|int $category): void
    {
        $query->where('category_id', $category instanceof Category ? $category->id : $category);
    }

    /**
     * MySQL full-text search on title and description.
     *
     * @param  Builder<self>  $query
     */
    #[Scope]
    protected function search(Builder $query, string $term): void
    {
        $query->whereFullText(['title', 'description'], $term);
    }

    /**
     * Start and end in Bangladesh time, for tickets and emails. The end repeats the date only when it is on another day.
     */
    public function dateRange(string $dateFormat): string
    {
        $timezone = config('brand.display_timezone');
        $startsAt = $this->starts_at->timezone($timezone);
        $endsAt = $this->ends_at?->timezone($timezone);
        $range = $startsAt->format("{$dateFormat} · g:i A");

        return $endsAt === null ? $range : $range.' – '.$endsAt->format($endsAt->isSameDay($startsAt) ? 'g:i A' : "{$dateFormat} · g:i A");
    }
}
