<?php

namespace App\Support\Scanning;

use App\Enums\ScanResult;
use App\Enums\TicketStatus;
use App\Events\CheckInRecorded;
use App\Models\Event;
use App\Models\ScanLog;
use App\Models\ScannerDevice;
use App\Models\Ticket;
use App\Support\Tickets\RotatingCode;
use Carbon\CarbonImmutable;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\DB;

/**
 * Reconcile scans from multiple gates by scan time. The earliest valid scan counts as entry
 * even if another device syncs first.
 */
class TicketScanner
{
    /** Device clocks drift; scans claiming to be further ahead are clamped. */
    private const MAX_CLOCK_SKEW_MINUTES = 5;

    /**
     * Use the device's scan ID to recognize retries. Lock the ticket while reconciling this
     * attempt with scans from other gates.
     *
     * @param  array{ulid: string, code: string, scanned_at: string, gate_id?: int|null, offline?: bool}  $scan
     */
    public function record(ScannerDevice $device, Event $event, array $scan): ScanLog
    {
        if ($existing = ScanLog::where('ulid', $scan['ulid'])->first()) {
            return $existing;
        }

        $scannedAt = CarbonImmutable::parse($scan['scanned_at'])->min(now()->addMinutes(self::MAX_CLOCK_SKEW_MINUTES));
        $gateId = isset($scan['gate_id']) && $event->gates()->whereKey($scan['gate_id'])->exists() ? (int) $scan['gate_id'] : null;

        try {
            return DB::transaction(function () use ($device, $event, $scan, $scannedAt, $gateId) {
                $ticket = $this->resolve($scan['code']);
                $ticket = $ticket ? Ticket::withTrashed()->whereKey($ticket->id)->with('event')->lockForUpdate()->first() : null;
                $result = $ticket !== null && ! $this->isLiveCode($ticket, $scan['code'], $scannedAt)
                    ? ScanResult::Expired
                    : $this->decide($event, $ticket, $scannedAt);

                CheckInRecorded::dispatch($event->ulid);

                return ScanLog::create([
                    'ulid' => strtolower($scan['ulid']),
                    'event_id' => $event->id,
                    'ticket_id' => $ticket?->id,
                    'scanner_device_id' => $device->id,
                    'gate_id' => $gateId,
                    'user_id' => $device->user_id,
                    'scanned_code' => mb_substr($scan['code'], 0, 255),
                    'result' => $result,
                    'was_offline' => (bool) ($scan['offline'] ?? false),
                    'scanned_at' => $scannedAt,
                    'synced_at' => now(),
                ]);
            });
        } catch (QueryException $exception) {
            // The same scan synced twice at once: the other request stored it.
            return ScanLog::where('ulid', strtolower($scan['ulid']))->first() ?? throw $exception;
        }
    }

    /**
     * Find the ticket a code points to: a signed QR payload, a rotating QR
     * code (whatever its age) or a 12-digit barcode. Deleted tickets are
     * found too, so the gate is told they are void rather than unknown.
     */
    public function resolve(string $code): ?Ticket
    {
        $code = trim($code);

        if ($rotating = RotatingCode::parse($code)) {
            $ticket = Ticket::withTrashed()->with('event')->where('ulid', $rotating['ulid'])->first();

            return $ticket !== null && RotatingCode::isAuthentic($ticket, $rotating['step'], $rotating['signature']) ? $ticket : null;
        }

        if (preg_match('/^'.Ticket::QR_PREFIX.'\.([0-9a-z]{26})\.([0-9a-f]{16})$/i', $code, $matches) === 1) {
            $ticket = Ticket::withTrashed()->with('event')->where('ulid', strtolower($matches[1]))->first();

            return $ticket?->hasValidSignature($ticket->event->ticket_secret) && hash_equals($ticket->signature, strtolower($matches[2])) ? $ticket : null;
        }

        if (preg_match('/^\d{12}$/', $code) === 1) {
            return Ticket::withTrashed()->where('short_code', $code)->first();
        }

        return null;
    }

    /**
     * Events with rotating codes accept only a rotating code from around the
     * time of the scan; static QR codes and barcodes are refused.
     */
    public function isLiveCode(Ticket $ticket, string $code, CarbonImmutable $scannedAt): bool
    {
        if (! $ticket->event->rotating_qr) {
            return true;
        }

        $rotating = RotatingCode::parse($code);

        return $rotating !== null && RotatingCode::isCurrent($rotating['step'], $scannedAt);
    }

    /**
     * Compare entry times even when scans arrive out of order. An earlier admission
     * replaces the recorded check-in and marks the later attempt as already used.
     */
    private function decide(Event $event, ?Ticket $ticket, CarbonImmutable $scannedAt): ScanResult
    {
        if ($event->hasEnded($scannedAt)) {
            return ScanResult::EventEnded;
        }

        if ($ticket === null) {
            return ScanResult::Invalid;
        }

        if ($ticket->event_id !== $event->id) {
            return ScanResult::WrongEvent;
        }

        if ($ticket->status === TicketStatus::Valid) {
            $ticket->update(['status' => TicketStatus::Used, 'checked_in_at' => $scannedAt]);

            return ScanResult::Valid;
        }

        if ($ticket->status === TicketStatus::Used) {
            if ($ticket->checked_in_at !== null && $scannedAt->lt($ticket->checked_in_at)) {
                // An earlier offline scan just arrived: it is the real entry.
                ScanLog::where('ticket_id', $ticket->id)->where('result', ScanResult::Valid)->update(['result' => ScanResult::AlreadyUsed]);
                $ticket->update(['checked_in_at' => $scannedAt]);

                return ScanResult::Valid;
            }

            return ScanResult::AlreadyUsed;
        }

        return ScanResult::Void;
    }
}
