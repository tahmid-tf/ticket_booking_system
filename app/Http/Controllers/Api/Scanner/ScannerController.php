<?php

namespace App\Http\Controllers\Api\Scanner;

use App\Enums\EventStatus;
use App\Enums\ScanResult;
use App\Http\Controllers\Controller;
use App\Models\Event;
use App\Models\Gate;
use App\Models\ScannerDevice;
use App\Models\Ticket;
use App\Models\TicketType;
use App\Support\Scanning\TicketScanner;
use Carbon\CarbonImmutable;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/**
 * List events for a gate device, download tickets for offline use and sync scans back to the
 * server.
 */
class ScannerController extends Controller
{
    public function events(Request $request): JsonResponse
    {
        $device = $this->device($request);

        $events = Event::where('organization_id', $device->organization_id)
            ->whereIn('status', [EventStatus::Published, EventStatus::Ended])
            ->where('starts_at', '>=', now()->subDays(2))
            ->where('starts_at', '<=', now()->addDays(60))
            ->with('gates')
            ->orderBy('starts_at')
            ->get();

        return response()->json([
            'device' => ['ulid' => $device->ulid, 'name' => $device->name],
            'events' => $events->map(fn (Event $event) => [
                'ulid' => $event->ulid,
                'title' => $event->title,
                'starts_at' => $event->starts_at->toIso8601String(),
                'gates' => config('features.gates') ? $event->gates->map(fn (Gate $gate) => ['id' => $gate->id, 'name' => $gate->name])->values() : [],
            ]),
        ]);
    }

    /**
     * Everything needed to validate tickets with no signal. With ?since= only
     * tickets updated at or after that time are sent.
     */
    public function manifest(Request $request, Event $event): JsonResponse
    {
        $device = $this->device($request);
        abort_unless($event->organization_id === $device->organization_id, 404);

        $since = $request->filled('since') ? CarbonImmutable::parse((string) $request->query('since')) : null;
        // The next sync starts at this time, including the same second.
        // Capture it before reading so changes during the query are picked up again.
        $serverTime = now();

        // Deleted tickets are included (as void) so offline scanners stop accepting them.
        $tickets = Ticket::withTrashed()->where('event_id', $event->id)
            ->when($since, fn ($query) => $query->where('updated_at', '>=', $since))
            ->with(['seat:id,label', 'latestValidScan.gate:id,name'])
            ->get(['id', 'ulid', 'short_code', 'ticket_type_id', 'seat_id', 'holder_name', 'status', 'checked_in_at']);

        $device->forceFill(['last_synced_at' => $serverTime])->saveQuietly();

        return response()->json([
            'server_time' => $serverTime->toIso8601String(),
            'full' => $since === null,
            'event' => [
                'ulid' => $event->ulid,
                'title' => $event->title,
                'starts_at' => $event->starts_at->toIso8601String(),
                'secret' => $event->ticket_secret,
                'rotating_qr' => $event->rotating_qr,
                'requires_id_check' => $event->requires_id_check,
            ],
            'gates' => config('features.gates') ? $event->gates()->get()->map(fn (Gate $gate) => ['id' => $gate->id, 'name' => $gate->name, 'ticket_type_ids' => $gate->ticket_type_ids]) : [],
            'ticket_types' => $event->ticketTypes()->get(['id', 'name'])->map(fn (TicketType $type) => ['id' => $type->id, 'name' => $type->name]),
            'tickets' => $tickets->map(fn (Ticket $ticket) => [
                'u' => $ticket->ulid,
                's' => $ticket->short_code,
                't' => $ticket->ticket_type_id,
                'n' => $ticket->holder_name,
                'seat' => $ticket->seat?->label,
                'st' => $ticket->status->value,
                'ci' => $ticket->checked_in_at?->toIso8601String(),
                'g' => $ticket->latestValidScan?->gate?->name,
            ]),
        ]);
    }

    /**
     * Replay the device's scans through TicketScanner. Flag a conflict when the device
     * admitted someone but the server rejected that scan.
     */
    public function sync(Request $request, Event $event, TicketScanner $scanner): JsonResponse
    {
        $device = $this->device($request);
        abort_unless($event->organization_id === $device->organization_id, 404);

        $validated = $request->validate([
            'scans' => ['required', 'array', 'max:500'],
            'scans.*.ulid' => ['required', 'string', 'size:26', 'alpha_num'],
            'scans.*.code' => ['required', 'string', 'max:255'],
            'scans.*.scanned_at' => ['required', 'date'],
            'scans.*.gate_id' => ['nullable', 'integer'],
            'scans.*.offline' => ['boolean'],
            'scans.*.local_result' => ['nullable', 'string'],
        ]);

        $results = collect($validated['scans'])->map(function (array $scan) use ($scanner, $device, $event) {
            $log = $scanner->record($device, $event, $scan);
            $ticket = $log->ticket()->first();

            return [
                'ulid' => $log->ulid,
                'result' => $log->result->value,
                // The gate let someone in that the server says had already entered.
                'conflict' => ($scan['local_result'] ?? null) === ScanResult::Valid->value && $log->result !== ScanResult::Valid,
                'ticket' => $ticket ? ['u' => $ticket->ulid, 'st' => $ticket->status->value, 'ci' => $ticket->checked_in_at?->toIso8601String()] : null,
            ];
        });

        return response()->json(['results' => $results->values()]);
    }

    private function device(Request $request): ScannerDevice
    {
        return $request->user();
    }
}
