<?php

namespace App\Support\Events;

use App\Enums\EventStatus;
use App\Enums\KycStatus;
use App\Events\EventCancelled;
use App\Models\Event;
use App\Models\GatewayFeeRule;
use App\Models\Plan;
use App\Models\TaxRule;
use App\Models\User;
use App\Support\Discovery\EventCatalog;
use App\Support\RichText;
use App\Support\SeatMaps\SeatMapLayout;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

/**
 * Event lifecycle: draft → in review (unless the organizer is verified) →
 * published → ended or cancelled.
 */
class EventPublisher
{
    private const MIN_DESCRIPTION_LENGTH = 20;

    /**
     * What still blocks publishing, by wizard step.
     *
     * @return list<array{key: string, step: string, label: string, done: bool}>
     */
    public function checklist(Event $event): array
    {
        $event->loadMissing(['ticketTypes', 'seatMap', 'organization']);
        $ticketTypes = $event->ticketTypes;
        $seated = $ticketTypes->where('is_seated', true);

        $startLabel = $event->starts_at?->isPast()
            ? __('Choose a later start: :time has already passed', ['time' => $event->starts_at->timezone(config('brand.display_timezone'))->translatedFormat('j M Y, g:i a')])
            : __('Set a start time in the future');

        $items = [
            ['basics', 'basics', __('Add a title and category'), filled($event->title) && $event->category_id !== null],
            ['description', 'basics', __('Write a full description of at least :count characters', ['count' => self::MIN_DESCRIPTION_LENGTH]), mb_strlen(RichText::toText($event->description)) >= self::MIN_DESCRIPTION_LENGTH],
            ['schedule', 'schedule', $startLabel, $this->hasValidSchedule($event)],
            ['location', 'schedule', __('Write the address or mark the event as online'), $event->is_online || $event->venue_id !== null],
            ['tickets', 'tickets', __('Add the number of seats'), $ticketTypes->where('quantity', '>', 0)->isNotEmpty()],
        ];

        if ($seated->isNotEmpty()) {
            $zones = $event->seatMap ? SeatMapLayout::fromArray($event->seatMap->layout)->zoneKeys() : [];
            $items[] = ['seating', 'tickets', __('Link every seated ticket to a zone on the seat map'), $event->seatMap !== null && $seated->every(fn ($type) => in_array($type->price_zone, $zones, true))];
        }

        if ($event->organization->kyc_status === KycStatus::Rejected) {
            $items[] = ['verification', 'publish', __('Fix your business verification'), false];
        }

        return array_map(fn (array $item) => ['key' => $item[0], 'step' => $item[1], 'label' => $item[2], 'done' => $item[3]], $items);
    }

    /**
     * An event waiting to go live needs a start in the future. Once it is live,
     * a start in the past just means it is running, so only the order of the
     * times matters.
     */
    private function hasValidSchedule(Event $event): bool
    {
        if ($event->starts_at === null || ($event->ends_at !== null && $event->ends_at->lte($event->starts_at))) {
            return false;
        }

        return in_array($event->status, [EventStatus::Draft, EventStatus::InReview], true) ? $event->starts_at->isFuture() : true;
    }

    public function isReady(Event $event): bool
    {
        return collect($this->checklist($event))->every('done');
    }

    /**
     * Publish straight away for verified organizers; otherwise queue for review.
     */
    public function submit(Event $event, User $actor): Event
    {
        if (! $event->isDraft()) {
            throw ValidationException::withMessages(['event' => __('Only drafts can be submitted.')]);
        }

        if (! $this->isReady($event)) {
            throw ValidationException::withMessages(['event' => __('Finish the checklist before publishing.')]);
        }

        if ($event->organization->kyc_status === KycStatus::Verified) {
            return $this->goLive($event, $actor);
        }

        $event->update(['status' => EventStatus::InReview, 'submitted_at' => now(), 'review_notes' => null]);
        $this->log($event, $actor, 'event_submitted');

        return $event;
    }

    public function approve(Event $event, User $reviewer): Event
    {
        if ($event->status !== EventStatus::InReview) {
            throw ValidationException::withMessages(['event' => __('Only events in review can be approved.')]);
        }

        return $this->goLive($event, $reviewer);
    }

    public function reject(Event $event, User $reviewer, string $notes): Event
    {
        if ($event->status !== EventStatus::InReview) {
            throw ValidationException::withMessages(['event' => __('Only events in review can be sent back.')]);
        }

        $event->update(['status' => EventStatus::Draft, 'review_notes' => $notes]);
        $this->log($event, $reviewer, 'event_rejected', ['notes' => $notes]);

        return $event;
    }

    public function cancel(Event $event, User $actor, string $reason): Event
    {
        if (! $event->isLive()) {
            throw ValidationException::withMessages(['event' => __('Only events in review or on sale can be cancelled.')]);
        }

        $event->update(['status' => EventStatus::Cancelled, 'cancelled_at' => now(), 'cancellation_reason' => $reason]);
        $this->log($event, $actor, 'event_cancelled', ['reason' => $reason]);

        EventCancelled::dispatch($event, $actor);

        return $event;
    }

    /**
     * Copy an event, its ticket types, questions and promo codes into a new draft.
     * Sale dates stay behind: they belong to the old dates and the wizard does not show them.
     */
    public function duplicate(Event $event, User $actor): Event
    {
        return DB::transaction(function () use ($event, $actor) {
            $event->loadMissing(['ticketTypes', 'questions', 'promoCodes', 'sessions', 'addons']);

            $copy = $event->replicate(['ulid', 'slug', 'ticket_secret', 'ticket_prefix', 'last_ticket_number', 'status', 'published_at', 'submitted_at', 'cancelled_at', 'cancellation_reason', 'review_notes', 'fee_snapshot', 'is_featured', 'sales_start_at', 'sales_end_at']);
            $copy->fill([
                'title' => __(':title (copy)', ['title' => $event->title]),
                'slug' => self::uniqueSlug($event->title),
                'status' => EventStatus::Draft,
                'rotating_qr' => false,
            ])->save();

            foreach ($event->ticketTypes as $ticketType) {
                $copy->ticketTypes()->create(self::copyable($ticketType->replicate(['event_id', 'event_session_id', 'quantity_sold', 'quantity_held', 'sales_start_at', 'sales_end_at', 'is_hidden'])));
            }

            foreach ($event->questions as $question) {
                $copy->questions()->create(self::copyable($question->replicate(['event_id'])));
            }

            foreach ($event->promoCodes as $promoCode) {
                $copy->promoCodes()->create(['uses' => 0, 'ticket_type_ids' => null] + self::copyable($promoCode->replicate(['event_id', 'uses', 'ticket_type_ids'])));
            }

            foreach ($event->sessions as $session) {
                $copy->sessions()->create(self::copyable($session->replicate(['event_id'])));
            }

            foreach ($event->addons as $addon) {
                $copy->addons()->attach($addon->id, $addon->pivot->only(['quantity', 'unit_price', 'total']));
            }

            $event->getFirstMedia('cover')?->copy($copy, 'cover', 'public');

            $this->log($copy, $actor, 'event_duplicated', ['from' => $event->ulid]);

            return $copy;
        });
    }

    /**
     * The fillable attributes of a replicated record, for creating its copy.
     *
     * @return array<string, mixed>
     */
    private static function copyable(Model $model): array
    {
        return Arr::only($model->attributesToArray(), $model->getFillable());
    }

    /**
     * Mark published events whose end (or start + 6 hours) has passed as ended.
     */
    public function markEnded(): int
    {
        $ended = Event::query()
            ->where('status', EventStatus::Published)
            ->where(fn ($query) => $query
                ->where('ends_at', '<', now())
                ->orWhere(fn ($query) => $query->whereNull('ends_at')->where('starts_at', '<', now()->subHours(6))))
            ->update(['status' => EventStatus::Ended]);

        if ($ended > 0) {
            EventCatalog::flush();
        }

        return $ended;
    }

    public static function uniqueSlug(string $title): string
    {
        $base = Str::slug($title) ?: 'event';

        return Str::limit($base, 70, '').'-'.Str::lower(Str::random(5));
    }

    private function goLive(Event $event, User $actor): Event
    {
        $plan = $event->sellingPlan();
        $plan->loadMissing('commissionTiers');

        $event->update([
            'status' => EventStatus::Published,
            'published_at' => now(),
            'submitted_at' => $event->submitted_at ?? now(),
            'review_notes' => null,
            'plan_id' => $plan->id,
            'fee_snapshot' => $this->feeSnapshot($plan),
        ]);

        $this->log($event, $actor, 'event_published', ['plan' => $plan->slug]);

        return $event;
    }

    /**
     * The rates this event sells under, frozen at publish time.
     *
     * @return array<string, mixed>
     */
    private function feeSnapshot(Plan $plan): array
    {
        return [
            'plan' => $plan->slug,
            'commission_bps' => $plan->commission_bps,
            'per_ticket_fixed' => $plan->per_ticket_fixed,
            'per_ticket_cap' => $plan->per_ticket_cap,
            'per_event_price' => $plan->per_event_price,
            'payout_delay_days' => $plan->payout_delay_days,
            'tiers' => $plan->commissionTiers->map->only(['min_attendees', 'max_attendees', 'commission_bps'])->values()->all(),
            'vat_bps' => TaxRule::inForce('vat')?->rate_bps ?? 0,
            'gateway_rules' => GatewayFeeRule::where('is_active', true)->get(['gateway', 'method', 'percent_bps', 'fixed'])->map(fn ($rule) => [
                'gateway' => $rule->gateway->value, 'method' => $rule->method, 'percent_bps' => $rule->percent_bps, 'fixed' => $rule->fixed,
            ])->all(),
            'gateway_on_ticket_price' => true,
            'captured_at' => now()->toIso8601String(),
        ];
    }

    /**
     * @param  array<string, mixed>  $properties
     */
    private function log(Event $event, User $actor, string $description, array $properties = []): void
    {
        activity('events')->causedBy($actor)->performedOn($event)->withProperties($properties)->log($description);
    }
}
