<?php

namespace App\Http\Controllers\Organizer;

use App\Enums\EventStatus;
use App\Enums\OrganizationRole;
use App\Enums\ScanResult;
use App\Enums\TicketStatus;
use App\Http\Controllers\Controller;
use App\Models\Event;
use App\Models\Gate as EntryGate;
use App\Models\Organization;
use App\Models\ScanLog;
use App\Models\ScannerDevice;
use App\Models\Ticket;
use App\Models\TicketType;
use App\Support\Scanning\CheckInDesk;
use Carbon\CarbonImmutable;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\Rule;
use Inertia\Inertia;
use Inertia\Response;

/**
 * Gate setup, scanner devices and the live check-in dashboard.
 */
class CheckInController extends Controller
{
    /** Width of one bar in the entry-rate chart. */
    private const BUCKET_MINUTES = 10;

    public function index(Request $request): Response
    {
        $organization = $this->organization($request);
        Gate::authorize('scanTickets', $organization);

        $events = $organization->events()
            ->when($request->user()->roleIn($organization) === OrganizationRole::Scanner, fn ($query) => $query->whereHas('scanners', fn ($scanners) => $scanners->whereKey($request->user()->id)))
            ->whereIn('status', [EventStatus::Published, EventStatus::Ended])
            ->where('starts_at', '>=', now()->subDays(7))
            ->withCount([
                'tickets as tickets_total' => fn ($query) => $query->whereIn('status', [TicketStatus::Valid, TicketStatus::Used]),
                'tickets as checked_in' => fn ($query) => $query->where('status', TicketStatus::Used),
            ])
            ->orderBy('starts_at')
            ->get();

        return Inertia::render('organizer/check-in/index', [
            'events' => $events->map(fn (Event $event) => [
                'ulid' => $event->ulid,
                'title' => $event->title,
                'starts_at' => $event->starts_at->toIso8601String(),
                'tickets_total' => (int) $event->tickets_total,
                'checked_in' => (int) $event->checked_in,
            ]),
            'devices' => ! config('features.device_scanner') ? null : $organization->scannerDevices()->with('user:id,name')->latest()->get()->map(fn (ScannerDevice $device) => [
                'ulid' => $device->ulid,
                'name' => $device->name,
                'registered_by' => $device->user?->name,
                'last_seen_at' => $device->last_seen_at?->toIso8601String(),
                'revoked' => $device->isRevoked(),
            ]),
            'canManage' => $request->user()->can('manageGates', $organization),
            'scanUrl' => config('features.device_scanner') && $request->user()->can('useScanner', $organization) ? route('scan') : null,
        ]);
    }

    public function show(Request $request, Event $event): Response
    {
        // Managers watch check-in without scanning anyone in.
        $watchesOnly = $request->user()->can('viewOperations', $this->organization($request)) && ! $request->user()->can('scan', $event);
        $organization = $this->authorizeEvent($request, $event, $watchesOnly ? 'viewOperations' : 'scanTickets');

        return Inertia::render('organizer/check-in/show', [
            'event' => ['ulid' => $event->ulid, 'title' => $event->title, 'starts_at' => $event->starts_at?->toIso8601String()],
            'gates' => config('features.gates') ? $event->gates()->orderBy('name')->get()->map(fn (EntryGate $gate) => ['id' => $gate->id, 'name' => $gate->name, 'ticket_type_ids' => $gate->ticket_type_ids]) : null,
            'ticketTypes' => $event->ticketTypes()->get(['id', 'name'])->map(fn (TicketType $type) => ['id' => $type->id, 'name' => $type->name]),
            'stats' => fn () => $this->stats($event),
            'canManage' => $request->user()->can('manageGates', $organization),
            'canScan' => ! $watchesOnly && $this->acceptsScans($event) && ! $event->hasEnded(),
            'hasEnded' => $event->hasEnded(),
            'watchesOnly' => $watchesOnly,
            'scanUrl' => config('features.device_scanner') && ! $watchesOnly ? route('scan') : null,
        ]);
    }

    /**
     * Check one person in, from a scanned code or a typed ticket number.
     * A typed number first returns the ticket, for staff to confirm the person.
     */
    public function scan(Request $request, Event $event, CheckInDesk $desk): JsonResponse
    {
        $this->authorizeEvent($request, $event, 'scanTickets');
        abort_unless($this->acceptsScans($event), 409);

        $validated = $request->validate([
            'code' => ['required', 'string', 'max:255'],
            'confirmed' => ['boolean'],
        ]);

        $ticket = $event->hasEnded() ? null : $desk->findByNumber($event, $validated['code']);

        if ($ticket !== null && ! ($validated['confirmed'] ?? false)) {
            return response()->json([
                'result' => 'confirm',
                'ticket' => $this->scannedTicket($ticket, withContact: true),
                'check_id' => $event->requires_id_check,
            ]);
        }

        $log = $ticket !== null
            ? $desk->confirm($event, $request->user(), $ticket)
            : $desk->scan($event, $request->user(), $validated['code']);

        return response()->json([
            'result' => $log->result->value,
            'ticket' => $log->ticket !== null && ! in_array($log->result, [ScanResult::WrongEvent, ScanResult::EventEnded], true) ? $this->scannedTicket($log->ticket, withContact: $log->result === ScanResult::AlreadyUsed) : null,
            'check_id' => $event->requires_id_check,
        ]);
    }

    private function acceptsScans(Event $event): bool
    {
        return in_array($event->status, [EventStatus::Published, EventStatus::Ended], true);
    }

    /**
     * The holder's phone and email are only sent when staff have to work out who they are talking to.
     *
     * @return array{number: string|null, holder: string|null, type: string|null, seat: string|null, checked_in_at: string|null, phone: string|null, email: string|null}
     */
    private function scannedTicket(Ticket $ticket, bool $withContact): array
    {
        $ticket->loadMissing(['ticketType:id,name', 'seat:id,label']);

        return [
            'number' => $ticket->number,
            'holder' => $ticket->holder_name,
            'type' => $ticket->ticketType?->name,
            'seat' => $ticket->seat?->label,
            'checked_in_at' => $ticket->checked_in_at?->toIso8601String(),
            'phone' => $withContact ? $ticket->holder_phone : null,
            'email' => $withContact ? $ticket->holder_email : null,
        ];
    }

    public function storeGate(Request $request, Event $event): RedirectResponse
    {
        $this->authorizeEvent($request, $event, 'manageGates');

        $event->gates()->create($this->gateAttributes($request, $event));

        return back()->with('success', __('Gate added.'));
    }

    public function updateGate(Request $request, Event $event, EntryGate $gate): RedirectResponse
    {
        $this->authorizeEvent($request, $event, 'manageGates');
        abort_unless($gate->event_id === $event->id, 404);

        $gate->update($this->gateAttributes($request, $event));

        return back()->with('success', __('Gate saved.'));
    }

    public function destroyGate(Request $request, Event $event, EntryGate $gate): RedirectResponse
    {
        $this->authorizeEvent($request, $event, 'manageGates');
        abort_unless($gate->event_id === $event->id, 404);

        $gate->delete();

        return back()->with('success', __('Gate removed.'));
    }

    /**
     * Mark the device as revoked and remove its tokens so it can no longer download tickets
     * or upload scans.
     */
    public function revokeDevice(Request $request, ScannerDevice $device): RedirectResponse
    {
        $organization = $this->organization($request);
        abort_unless($device->organization_id === $organization->id, 404);
        Gate::authorize('manageGates', $organization);

        $device->forceFill(['revoked_at' => now()])->save();
        $device->tokens()->delete();

        activity('scanning')->causedBy($request->user())->performedOn($device)->log('scanner_revoked');

        return back()->with('success', __('Scanner revoked. It can no longer download or sync tickets.'));
    }

    /**
     * Count admissions from ticket status and scan attempts from the log. One ticket can
     * produce several attempts at the gate.
     *
     * @return array{tickets_total: int, checked_in: int, duplicates: int, invalid: int, by_type: list<array{name: string, total: int, checked_in: int}>, by_gate: list<array{name: string, count: int}>, rate: list<array{at: string, count: int}>, recent: list<array<string, mixed>>}
     */
    private function stats(Event $event): array
    {
        $counts = Ticket::where('event_id', $event->id)
            ->whereIn('status', [TicketStatus::Valid, TicketStatus::Used])
            ->selectRaw('ticket_type_id, count(*) as total, sum(case when status = ? then 1 else 0 end) as checked_in', [TicketStatus::Used->value])
            ->groupBy('ticket_type_id')
            ->get()
            ->keyBy('ticket_type_id');

        $results = ScanLog::where('event_id', $event->id)->selectRaw('result, count(*) as total')->groupBy('result')->pluck('total', 'result');

        $gateNames = $event->gates()->pluck('name', 'id');
        $byGate = ScanLog::where('event_id', $event->id)->where('result', ScanResult::Valid)
            ->selectRaw('gate_id, count(*) as total')->groupBy('gate_id')->pluck('total', 'gate_id');

        return [
            'tickets_total' => (int) $counts->sum('total'),
            'checked_in' => (int) $counts->sum('checked_in'),
            'duplicates' => (int) ($results[ScanResult::AlreadyUsed->value] ?? 0),
            'invalid' => (int) (($results[ScanResult::Invalid->value] ?? 0) + ($results[ScanResult::WrongEvent->value] ?? 0) + ($results[ScanResult::Void->value] ?? 0) + ($results[ScanResult::Expired->value] ?? 0)),
            'by_type' => $event->ticketTypes()->get(['id', 'name'])->map(fn (TicketType $type) => [
                'name' => $type->name,
                'total' => (int) ($counts[$type->id]->total ?? 0),
                'checked_in' => (int) ($counts[$type->id]->checked_in ?? 0),
            ])->values()->all(),
            'by_gate' => $byGate->map(fn ($total, $gateId) => ['name' => $gateNames[$gateId] ?? __('Any gate'), 'count' => (int) $total])->sortByDesc('count')->values()->all(),
            'rate' => $this->entryRate($event),
            'recent' => ScanLog::where('event_id', $event->id)
                ->with(['ticket:id,number,holder_name', 'gate:id,name', 'device:id,name', 'user:id,name'])
                ->latest('scanned_at')->latest('id')->limit(12)->get()
                ->map(fn (ScanLog $log) => [
                    'ulid' => $log->ulid,
                    'result' => $log->result->value,
                    'number' => $log->result === ScanResult::WrongEvent ? null : $log->ticket?->number,
                    'holder' => $log->result === ScanResult::WrongEvent ? null : $log->ticket?->holder_name,
                    'gate' => $log->gate?->name,
                    'device' => $log->device?->name ?? $log->user?->name,
                    'was_offline' => $log->was_offline,
                    'scanned_at' => $log->scanned_at->toIso8601String(),
                ])->all(),
        ];
    }

    /**
     * Admissions per ten minutes, from the first entry to the last (at most the
     * latest 36 bars, six hours).
     *
     * @return list<array{at: string, count: int}>
     */
    private function entryRate(Event $event): array
    {
        $times = ScanLog::where('event_id', $event->id)->where('result', ScanResult::Valid)->orderBy('scanned_at')->pluck('scanned_at');

        if ($times->isEmpty()) {
            return [];
        }

        $bucket = fn (CarbonImmutable $time) => $time->setTime($time->hour, intdiv($time->minute, self::BUCKET_MINUTES) * self::BUCKET_MINUTES);
        $counts = $times->countBy(fn ($time) => $bucket(CarbonImmutable::parse($time))->toIso8601String());

        $end = $bucket(CarbonImmutable::parse($times->last()));
        $start = max($bucket(CarbonImmutable::parse($times->first())), $end->subMinutes(self::BUCKET_MINUTES * 35));
        $bars = [];

        for ($at = $start; $at->lte($end); $at = $at->addMinutes(self::BUCKET_MINUTES)) {
            $bars[] = ['at' => $at->toIso8601String(), 'count' => (int) ($counts[$at->toIso8601String()] ?? 0)];
        }

        return $bars;
    }

    /**
     * An empty selection in the form means all ticket types are welcome. Store null because
     * Gate::admits treats an empty list as allowing none.
     *
     * @return array{name: string, ticket_type_ids: list<int>|null}
     */
    private function gateAttributes(Request $request, Event $event): array
    {
        $validated = $request->validate([
            'name' => ['required', 'string', 'max:60'],
            'ticket_type_ids' => ['nullable', 'array'],
            'ticket_type_ids.*' => ['integer', Rule::exists('ticket_types', 'id')->where('event_id', $event->id)],
        ]);

        $types = array_values(array_unique(array_map('intval', $validated['ticket_type_ids'] ?? [])));

        return ['name' => trim($validated['name']), 'ticket_type_ids' => $types === [] ? null : $types];
    }

    /**
     * Check organization access first. Scanning also requires permission for this
     * particular event, which matters for assigned gate staff.
     */
    private function authorizeEvent(Request $request, Event $event, string $ability): Organization
    {
        $organization = $this->organization($request);
        abort_unless($event->organization_id === $organization->id, 404);
        Gate::authorize($ability, $organization);

        if ($ability === 'scanTickets') {
            Gate::authorize('scan', $event);
        }

        return $organization;
    }

    private function organization(Request $request): Organization
    {
        return $request->attributes->get('organization');
    }
}
