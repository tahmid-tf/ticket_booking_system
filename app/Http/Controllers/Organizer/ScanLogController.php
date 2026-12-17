<?php

namespace App\Http\Controllers\Organizer;

use App\Enums\OrganizationRole;
use App\Enums\ScanResult;
use App\Http\Controllers\Controller;
use App\Models\Event;
use App\Models\Organization;
use App\Models\ScanLog;
use App\Models\User;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Query\JoinClause;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\Rule;
use Inertia\Inertia;
use Inertia\Response;

/**
 * Every check-in and refused scan across the organizer's events.
 */
class ScanLogController extends Controller
{
    private const SORTS = ['time', 'number', 'name', 'event'];

    private const RESULTS = ['valid', 'already_used', 'rejected'];

    public function index(Request $request): Response
    {
        /** @var Organization $organization */
        $organization = $request->attributes->get('organization');
        Gate::authorize('scanTickets', $organization);

        $validated = $request->validate([
            'search' => ['nullable', 'string', 'max:100'],
            'event' => ['nullable', 'string', 'size:26'],
            'result' => ['nullable', Rule::in(self::RESULTS)],
            'sort' => ['nullable', Rule::in(self::SORTS)],
            'direction' => ['nullable', Rule::in(['asc', 'desc'])],
        ]);

        $filters = [
            'search' => trim((string) ($validated['search'] ?? '')),
            'event' => (string) ($validated['event'] ?? ''),
            'result' => (string) ($validated['result'] ?? ''),
            'sort' => (string) ($validated['sort'] ?? 'time'),
            'direction' => (string) ($validated['direction'] ?? 'desc'),
        ];

        $scanner = $request->user()->roleIn($organization) === OrganizationRole::Scanner ? $request->user() : null;
        $roles = $organization->members()->withTrashed()->get(['users.id'])->mapWithKeys(fn (User $member) => [$member->id => $member->pivot->role]);

        return Inertia::render('organizer/scans/index', [
            'scans' => $this->query($organization, $filters, $scanner)
                ->paginate(25)
                ->withQueryString()
                ->through(fn (ScanLog $log) => [
                    'ulid' => $log->ulid,
                    'result' => $log->result->value,
                    'number' => $log->ticket_number,
                    'holder' => $log->holder_name,
                    'type' => $log->type_name,
                    'event' => ['ulid' => $log->event_ulid, 'title' => $log->event_title],
                    'by' => $log->scanner_name ?? $log->user?->name ?? $log->device?->name,
                    'by_role' => $this->scannedByRole($log, $roles->get($log->user_id)),
                    'scanned_at' => $log->scanned_at->toIso8601String(),
                ]),
            'filters' => $filters,
            'events' => $organization->events()->whereHas('scanLogs')
                ->when($scanner !== null, fn ($query) => $query->whereHas('scanners', fn ($scanners) => $scanners->whereKey($scanner->id)))
                ->latest('starts_at')->get(['ulid', 'title'])
                ->map(fn (Event $event) => ['ulid' => $event->ulid, 'title' => $event->title]),
        ]);
    }

    /**
     * @param  array{search: string, event: string, result: string, sort: string, direction: string}  $filters
     * @param  User|null  $scanner  scanner staff see only the events they are assigned to
     * @return Builder<ScanLog>
     */
    private function query(Organization $organization, array $filters, ?User $scanner): Builder
    {
        $like = '%'.addcslashes($filters['search'], '%_\\').'%';

        $query = ScanLog::query()
            ->join('events', 'events.id', '=', 'scan_logs.event_id')
            // A ticket for another event may belong to another organizer, so its details stay out.
            ->leftJoin('tickets', fn (JoinClause $join) => $join->on('tickets.id', '=', 'scan_logs.ticket_id')->on('tickets.event_id', '=', 'scan_logs.event_id'))
            ->leftJoin('ticket_types', 'ticket_types.id', '=', 'tickets.ticket_type_id')
            ->where('events.organization_id', $organization->id)
            ->when($scanner !== null, fn (Builder $query) => $query->whereIn('scan_logs.event_id', $scanner->scannerEvents()->select('events.id')))
            ->when($filters['event'] !== '', fn (Builder $query) => $query->where('events.ulid', $filters['event']))
            ->when($filters['result'] === 'rejected', fn (Builder $query) => $query->whereNotIn('scan_logs.result', [ScanResult::Valid, ScanResult::AlreadyUsed]))
            ->when(in_array($filters['result'], ['valid', 'already_used'], true), fn (Builder $query) => $query->where('scan_logs.result', $filters['result']))
            ->when($filters['search'] !== '', fn (Builder $query) => $query->where(fn (Builder $query) => $query
                ->where('tickets.holder_name', 'like', $like)
                ->orWhere('tickets.number', 'like', $like)))
            ->select('scan_logs.*', 'events.ulid as event_ulid', 'events.title as event_title', 'tickets.number as ticket_number', 'tickets.holder_name', 'ticket_types.name as type_name')
            ->with(['user:id,name,managed_by_organization_id', 'device:id,name']);

        match ($filters['sort']) {
            // DN-100 comes after DN-99, and scans without a ticket go last.
            'number' => $query->orderByRaw('tickets.number is null')->orderBy('events.ticket_prefix', $filters['direction'])->orderByRaw('char_length(tickets.number) '.$filters['direction'])->orderBy('tickets.number', $filters['direction']),
            'name' => $query->orderByRaw('tickets.holder_name is null')->orderBy('tickets.holder_name', $filters['direction']),
            'event' => $query->orderBy('events.title', $filters['direction']),
            default => $query->orderBy('scan_logs.scanned_at', $filters['direction'])->orderBy('scan_logs.id', $filters['direction']),
        };

        return $filters['sort'] === 'time' ? $query : $query->latest('scan_logs.scanned_at')->latest('scan_logs.id');
    }

    /**
     * Whether a scan came from gate staff or from the organizer's own team, so history shows who was at the gate.
     */
    private function scannedByRole(ScanLog $log, ?OrganizationRole $role): ?string
    {
        if ($log->user_id === null) {
            return $log->scanner_device_id !== null ? 'scanner' : null;
        }

        if ($log->user?->isManagedAccount() || $role === OrganizationRole::Scanner) {
            return 'scanner';
        }

        return $role !== null ? 'organizer' : null;
    }
}
