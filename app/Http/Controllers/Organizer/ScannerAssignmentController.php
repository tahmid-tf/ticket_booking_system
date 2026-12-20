<?php

namespace App\Http\Controllers\Organizer;

use App\Enums\EventStatus;
use App\Enums\OrganizationRole;
use App\Http\Controllers\Controller;
use App\Models\Event;
use App\Models\Organization;
use App\Models\User;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response;

/**
 * Which scanner staff work the gate at which event. Scanner staff can only
 * check tickets in at the events they are assigned to.
 */
class ScannerAssignmentController extends Controller
{
    /** Events that ended longer ago than this drop off the list. */
    private const RECENT_DAYS = 7;

    public function index(Request $request): Response
    {
        $organization = $this->organization($request);
        Gate::authorize('viewOperations', $organization);

        $events = $organization->events()
            ->where('status', '!=', EventStatus::Cancelled)
            ->where(fn ($query) => $query->where('ends_at', '>=', now()->subDays(self::RECENT_DAYS))
                ->orWhere(fn ($query) => $query->whereNull('ends_at')->where('starts_at', '>=', now()->subDays(self::RECENT_DAYS))))
            ->with(['scanners:id', 'venue:id,name'])
            ->orderBy('starts_at')
            ->get();
        $busy = $this->busyScanners($organization);

        return Inertia::render('organizer/scanner-assignments', [
            'events' => $events->map(fn (Event $event) => [
                'ulid' => $event->ulid,
                'title' => $event->title,
                'starts_at' => $event->starts_at->toIso8601String(),
                'status' => $event->status->value,
                'venue' => $event->venue?->name,
                'scanner_ids' => $event->scanners->pluck('id')->all(),
            ]),
            'scanners' => $this->scanners($organization)->map(fn (User $user) => [
                'id' => $user->id,
                'name' => $user->name,
                'email' => $user->email,
                'is_account' => $user->isManagedAccount(),
                'frozen' => $user->isFrozen(),
                'busy_at' => $busy->get($user->id)?->map(fn (Event $event) => ['ulid' => $event->ulid, 'title' => $event->title])->values()->all() ?? [],
            ])->values(),
            'canManage' => $request->user()->can('assignScanners', $organization),
        ]);
    }

    /**
     * Replace all scanner assignments for this event after checking team membership and
     * conflicts with other events.
     */
    public function update(Request $request, Event $event): RedirectResponse
    {
        $organization = $this->organization($request);
        abort_unless($event->organization_id === $organization->id, 404);
        Gate::authorize('assignScanners', $organization);

        $validated = $request->validate([
            'scanner_ids' => ['present', 'array'],
            'scanner_ids.*' => ['integer', Rule::in($this->scanners($organization)->pluck('id')->all())],
        ]);

        $scannerIds = array_values(array_unique($validated['scanner_ids']));
        $this->ensureNotBusyElsewhere($organization, $event, $scannerIds);

        $event->scanners()->sync($scannerIds);

        activity('organizer')->causedBy($request->user())->performedOn($event)
            ->withProperties(['scanner_ids' => $validated['scanner_ids']])->log('scanners_assigned');

        return back()->with('success', __('Scanners updated for :event.', ['event' => $event->title]));
    }

    /**
     * Takes one scanner off one event; they lose access to its check-in straight away.
     */
    public function destroy(Request $request, Event $event, int $scanner): RedirectResponse
    {
        $organization = $this->organization($request);
        abort_unless($event->organization_id === $organization->id, 404);
        Gate::authorize('assignScanners', $organization);

        $user = $event->scanners()->findOrFail($scanner);
        $event->scanners()->detach($user->id);

        activity('organizer')->causedBy($request->user())->performedOn($event)
            ->withProperties(['scanner_id' => $user->id])->log('scanner_unassigned');

        return back()->with('success', __(':name removed from :event.', ['name' => $user->name, 'event' => $event->title]));
    }

    /**
     * A scanner works one event at a time. Once that event ends or is cancelled
     * they are free for the next one.
     *
     * @param  list<int>  $scannerIds
     */
    private function ensureNotBusyElsewhere(Organization $organization, Event $event, array $scannerIds): void
    {
        $busy = $this->busyScanners($organization, except: $event)->only($scannerIds);

        if ($busy->isEmpty()) {
            return;
        }

        $messages = $busy->map(fn (Collection $events, int $userId) => __(':name already works at :event. Remove them there first.', [
            'name' => User::find($userId)?->name,
            'event' => $events->first()->title,
        ]));

        throw ValidationException::withMessages(['scanner_ids' => $messages->values()->all()]);
    }

    /**
     * Scanners already assigned to an event that has not ended, keyed by user id.
     *
     * @return Collection<int, Collection<int, Event>>
     */
    private function busyScanners(Organization $organization, ?Event $except = null): Collection
    {
        $events = $organization->events()
            ->where('status', '!=', EventStatus::Cancelled)
            ->where(fn ($query) => $query->where('ends_at', '>=', now())->orWhere(fn ($query) => $query->whereNull('ends_at')->where('starts_at', '>=', now()->startOfDay())))
            ->when($except, fn ($query) => $query->whereKeyNot($except->id))
            ->with('scanners:id')
            ->orderBy('starts_at')
            ->get();

        $busy = collect();

        foreach ($events as $event) {
            foreach ($event->scanners as $scanner) {
                $busy[$scanner->id] = ($busy[$scanner->id] ?? collect())->push($event);
            }
        }

        return $busy;
    }

    /**
     * Everyone on the team with the Scanner role, shared logins first.
     *
     * @return Collection<int, User>
     */
    private function scanners(Organization $organization): Collection
    {
        return $organization->members()
            ->wherePivot('role', OrganizationRole::Scanner->value)
            ->orderByRaw('managed_by_organization_id is null')
            ->orderBy('users.id')
            ->get();
    }

    private function organization(Request $request): Organization
    {
        return $request->attributes->get('organization');
    }
}
