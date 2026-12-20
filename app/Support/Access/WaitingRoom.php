<?php

namespace App\Support\Access;

use App\Models\Event;
use App\Models\WaitingRoomEntry;
use Carbon\CarbonInterface;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Random\Randomizer;

/**
 * Shuffle everyone waiting when sales open, then add later arrivals in order. Calculate
 * admissions from elapsed minutes and the event's rate so the queue can advance without a
 * background worker.
 */
class WaitingRoom
{
    /** The queue page opens this long before sales do. */
    public const OPENS_BEFORE_MINUTES = 30;

    /** How long an admitted buyer has to hold tickets. */
    public const ADMISSION_MINUTES = 15;

    private const SESSION_KEY = 'waiting_room';

    public function __construct(private Randomizer $randomizer = new Randomizer) {}

    /**
     * When the queue starts letting people in.
     */
    public function opensAt(Event $event): CarbonInterface
    {
        return $event->sales_start_at ?? $event->published_at ?? $event->created_at;
    }

    /**
     * The room is in force from shortly before sales open until sales close.
     */
    public function isActive(Event $event, ?CarbonInterface $at = null): bool
    {
        $at ??= now();

        return $event->waiting_room
            && $this->opensAt($event)->copy()->subMinutes(self::OPENS_BEFORE_MINUTES)->lte($at)
            && ($event->isOnSale($at) || ($event->sales_start_at?->isAfter($at) ?? false));
    }

    /**
     * Join the queue (or find this browser's existing place).
     */
    public function join(Event $event, Request $request): WaitingRoomEntry
    {
        $existing = $this->entryFor($event, $request);

        if ($existing !== null && ($existing->expires_at === null || $existing->expires_at->isFuture())) {
            return $existing;
        }

        // A turn that ran out goes to the back of the queue.
        $existing?->delete();
        WaitingRoomEntry::where('event_id', $event->id)->where('session_id', $request->session()->getId())->delete();

        $entry = WaitingRoomEntry::firstOrCreate(
            ['event_id' => $event->id, 'session_id' => $request->session()->getId()],
            ['token' => (string) Str::ulid(), 'user_id' => $request->user()?->id, 'ip_address' => $request->ip(), 'joined_at' => now()],
        );

        $request->session()->put(self::SESSION_KEY.'.'.$event->id, $entry->token);

        return $entry;
    }

    /**
     * This browser's place in the queue, if it has one. The token lives in the
     * session data, so it survives the session id changing on sign-in.
     */
    public function entryFor(Event $event, Request $request): ?WaitingRoomEntry
    {
        $token = $request->session()->get(self::SESSION_KEY.'.'.$event->id);

        return $token === null ? null : WaitingRoomEntry::where('event_id', $event->id)->where('token', $token)->first();
    }

    /**
     * May this browser hold tickets now?
     */
    public function admits(Event $event, Request $request): bool
    {
        if (! $this->isActive($event)) {
            return true;
        }

        $entry = $this->entryFor($event, $request);

        return $entry !== null && $this->refresh($event, $entry)->admitted_at !== null && $entry->expires_at->isFuture();
    }

    /**
     * Assign places if due, admit the entry when its turn has come, and
     * report where it stands.
     *
     * @return array{state: 'waiting'|'queued'|'admitted'|'expired', opens_at: string, position: int|null, ahead: int|null, wait_minutes: int|null, expires_at: string|null}
     */
    public function status(Event $event, WaitingRoomEntry $entry): array
    {
        $entry = $this->refresh($event, $entry);
        $opensAt = $this->opensAt($event);

        $state = match (true) {
            $entry->admitted_at !== null && $entry->expires_at->isPast() => 'expired',
            $entry->admitted_at !== null => 'admitted',
            $entry->position === null => 'waiting',
            default => 'queued',
        };

        $ahead = $entry->position === null ? null : max(0, $entry->position - $this->admittedCount($event) - 1);

        return [
            'state' => $state,
            'opens_at' => $opensAt->toIso8601String(),
            'position' => $entry->position,
            'ahead' => $state === 'queued' ? $ahead : null,
            'wait_minutes' => $state === 'queued' ? max(1, (int) ceil(($ahead + 1) / max(1, $event->waiting_room_rate))) : null,
            'expires_at' => $entry->expires_at?->toIso8601String(),
        ];
    }

    /**
     * How many places have been let in so far: one batch at opening, then
     * another every minute.
     */
    public function admittedCount(Event $event, ?CarbonInterface $at = null): int
    {
        $at ??= now();
        $opensAt = $this->opensAt($event);

        if ($opensAt->isAfter($at)) {
            return 0;
        }

        return ((int) floor($opensAt->diffInSeconds($at) / 60) + 1) * max(1, $event->waiting_room_rate);
    }

    /**
     * Give every unplaced entry a place, once sales have opened. Early
     * arrivals are shuffled; anyone later goes to the back in join order.
     */
    public function assignPositions(Event $event): void
    {
        $opensAt = $this->opensAt($event);

        if ($opensAt->isFuture() || ! $event->waitingRoomEntries()->whereNull('position')->exists()) {
            return;
        }

        DB::transaction(function () use ($event, $opensAt) {
            // Two browsers can poll at the same time. Lock the event before reading
            // the last position so each batch starts where the previous one ended.
            Event::whereKey($event->id)->lockForUpdate()->first();

            $unplaced = $event->waitingRoomEntries()->whereNull('position')->orderBy('id')->get(['id', 'joined_at']);
            [$early, $late] = $unplaced->partition(fn (WaitingRoomEntry $entry) => $entry->joined_at->lt($opensAt));

            $order = [...$this->randomizer->shuffleArray($early->pluck('id')->all()), ...$late->pluck('id')->all()];
            $next = (int) $event->waitingRoomEntries()->max('position');

            foreach (array_chunk($order, 500) as $chunk) {
                $cases = [];
                $bindings = [];

                foreach ($chunk as $id) {
                    $cases[] = 'WHEN ? THEN ?';
                    array_push($bindings, $id, ++$next);
                }

                $placeholders = implode(',', array_fill(0, count($chunk), '?'));

                DB::update(
                    'UPDATE waiting_room_entries SET position = CASE id '.implode(' ', $cases).' END WHERE id IN ('.$placeholders.')',
                    [...$bindings, ...$chunk],
                );
            }
        });
    }

    /**
     * Remove queue entries for events that have already started.
     */
    public function prune(): int
    {
        return WaitingRoomEntry::whereHas('event', fn ($query) => $query->where('starts_at', '<', now()))->delete();
    }

    /**
     * Start the buyer's admission window the first time their queue position qualifies.
     * Later polls keep the original expiry.
     */
    private function refresh(Event $event, WaitingRoomEntry $entry): WaitingRoomEntry
    {
        if ($entry->position === null) {
            $this->assignPositions($event);
            $entry->refresh();
        }

        if ($entry->admitted_at === null && $entry->position !== null && $entry->position <= $this->admittedCount($event)) {
            $entry->update(['admitted_at' => now(), 'expires_at' => now()->addMinutes(self::ADMISSION_MINUTES)]);
        }

        return $entry;
    }
}
