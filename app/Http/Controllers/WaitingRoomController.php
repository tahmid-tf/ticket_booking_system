<?php

namespace App\Http\Controllers;

use App\Enums\EventStatus;
use App\Models\Event;
use App\Support\Access\Turnstile;
use App\Support\Access\WaitingRoom;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

/**
 * Manage queue entry and admission before buyers can reserve tickets for a high-demand
 * event.
 */
class WaitingRoomController extends Controller
{
    public function __construct(private WaitingRoom $room) {}

    /**
     * Restore the browser's existing queue position on refresh. Opening this page alone
     * does not join the queue.
     */
    public function show(Request $request, Event $event): Response|RedirectResponse
    {
        if (! $event->waiting_room || $event->status !== EventStatus::Published) {
            return redirect()->route('events.show', $event);
        }

        $entry = $this->room->entryFor($event, $request);
        $opensAt = $this->room->opensAt($event);

        return Inertia::render('queue/show', [
            'event' => [
                'slug' => $event->slug,
                'title' => $event->title,
                'starts_at' => $event->starts_at->toIso8601String(),
            ],
            'queueOpensAt' => $opensAt->copy()->subMinutes(WaitingRoom::OPENS_BEFORE_MINUTES)->toIso8601String(),
            'salesOpenAt' => $opensAt->toIso8601String(),
            'isActive' => $this->room->isActive($event),
            'status' => $entry ? $this->room->status($event, $entry) : null,
            'admissionMinutes' => WaitingRoom::ADMISSION_MINUTES,
            'turnstileSiteKey' => Turnstile::siteKey(),
        ]);
    }

    public function store(Request $request, Event $event, Turnstile $turnstile): RedirectResponse
    {
        abort_unless($event->status === EventStatus::Published, 404);

        if (! $this->room->isActive($event)) {
            return redirect()->route($event->waiting_room ? 'events.queue' : 'events.show', $event);
        }

        $turnstile->ensure($request->input(Turnstile::FIELD), $request->ip());
        $this->room->join($event, $request);

        return redirect()->route('events.queue', $event);
    }

    public function status(Request $request, Event $event): JsonResponse
    {
        $entry = $this->room->entryFor($event, $request);
        abort_if($entry === null, 404);

        return response()->json($this->room->status($event, $entry));
    }
}
