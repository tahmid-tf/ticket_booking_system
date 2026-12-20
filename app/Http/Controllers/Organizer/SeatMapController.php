<?php

namespace App\Http\Controllers\Organizer;

use App\Http\Controllers\Controller;
use App\Models\Event;
use App\Models\Organization;
use App\Models\SeatMap;
use App\Models\Venue;
use App\Support\SeatMaps\SeatMapLayout;
use App\Support\SeatMaps\SeatMapWriter;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\Rule;
use Inertia\Inertia;
use Inertia\Response;

/**
 * The seat map designer. Organizers design maps for their own venues;
 * shared venues' maps can be used but not edited.
 */
class SeatMapController extends Controller
{
    public function __construct(private SeatMapWriter $writer) {}

    public function create(Request $request, Venue $venue): Response
    {
        $this->authorizeVenue($request, $venue);

        return Inertia::render('organizer/seat-maps/edit', [
            'venue' => $venue->only(['id', 'name']),
            'seatMap' => null,
            'returnTo' => $this->returnEvent($request)?->ulid,
            'locked' => false,
        ]);
    }

    public function store(Request $request, Venue $venue): RedirectResponse
    {
        $this->authorizeVenue($request, $venue);
        $validated = $this->validated($request, $venue);

        $seatMap = $this->writer->create($venue, $validated['name'], SeatMapLayout::fromArray($validated['layout']));

        return $this->afterSave($request, $seatMap, __('Seat map saved with :count seats.', ['count' => $seatMap->seat_count]));
    }

    public function edit(Request $request, Venue $venue, SeatMap $seatMap): Response
    {
        $this->authorizeVenue($request, $venue);
        abort_unless($seatMap->venue_id === $venue->id, 404);

        return Inertia::render('organizer/seat-maps/edit', [
            'venue' => $venue->only(['id', 'name']),
            'seatMap' => ['id' => $seatMap->id, 'name' => $seatMap->name, 'version' => $seatMap->version, 'layout' => $seatMap->layout],
            'returnTo' => $this->returnEvent($request)?->ulid,
            'locked' => $this->writer->isLocked($seatMap),
        ]);
    }

    /**
     * Save edits through SeatMapWriter and use the returned map because a locked layout
     * produces a new version with its own ID.
     */
    public function update(Request $request, Venue $venue, SeatMap $seatMap): RedirectResponse
    {
        $this->authorizeVenue($request, $venue);
        abort_unless($seatMap->venue_id === $venue->id, 404);
        $validated = $this->validated($request, $venue, $seatMap);

        $saved = $this->writer->update($seatMap, $validated['name'], SeatMapLayout::fromArray($validated['layout']));

        return $this->afterSave($request, $saved, $saved->is($seatMap)
            ? __('Seat map saved with :count seats.', ['count' => $saved->seat_count])
            : __('Saved as version :version. Events already on sale keep the previous layout.', ['version' => $saved->version]));
    }

    /**
     * @return array{name: string, layout: array<string, mixed>}
     */
    private function validated(Request $request, Venue $venue, ?SeatMap $seatMap = null): array
    {
        return $request->validate([
            'name' => ['required', 'string', 'max:60', Rule::unique('seat_maps', 'name')->where('venue_id', $venue->id)->whereNull('deleted_at')->ignore($seatMap?->id)->where(fn ($query) => $seatMap ? $query->where('name', '!=', $seatMap->name) : $query)],
            'layout' => ['required', 'array'],
        ]);
    }

    /**
     * Attach the saved map to a draft or an event without a map. Keep an existing map on a
     * published event so issued tickets still point to the right seats.
     */
    private function afterSave(Request $request, SeatMap $seatMap, string $message): RedirectResponse
    {
        $event = $this->returnEvent($request);

        if ($event !== null) {
            if ($event->isDraft() || $event->seat_map_id === null) {
                $event->update(['seat_map_id' => $seatMap->id]);
            }

            return redirect()->route('organizer.events.edit', [$event, 'tickets'])->with('success', $message);
        }

        return redirect()->route('organizer.seat-maps.edit', [$seatMap->venue_id, $seatMap])->with('success', $message);
    }

    /**
     * The event the organizer came from, if it is theirs and at this venue.
     */
    private function returnEvent(Request $request): ?Event
    {
        $ulid = $request->input('return_to');

        return $ulid ? $this->organization($request)->events()->where('ulid', $ulid)->first() : null;
    }

    private function authorizeVenue(Request $request, Venue $venue): void
    {
        $organization = $this->organization($request);

        abort_unless($venue->organization_id === $organization->id, 403, __('Only venues you added can have their seat maps edited.'));
        Gate::authorize('manageEvents', $organization);
    }

    private function organization(Request $request): Organization
    {
        return $request->attributes->get('organization');
    }
}
