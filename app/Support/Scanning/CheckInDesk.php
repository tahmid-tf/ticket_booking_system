<?php

namespace App\Support\Scanning;

use App\Enums\ScanResult;
use App\Enums\TicketStatus;
use App\Events\CheckInRecorded;
use App\Models\Event;
use App\Models\ScanLog;
use App\Models\Ticket;
use App\Models\User;
use App\Support\Tickets\TicketNumbers;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;

/**
 * Online check-in from an event's check-in page. A ticket lets one person in, once.
 */
class CheckInDesk
{
    public function __construct(private TicketScanner $scanner) {}

    /**
     * The ticket behind a typed number such as "DN-01", for staff to confirm
     * who it belongs to. Null when the text is not a number of this event.
     */
    public function findByNumber(Event $event, string $typed): ?Ticket
    {
        $number = TicketNumbers::normalize($event, $typed);

        return $number === null ? null : Ticket::withTrashed()->where('event_id', $event->id)->where('number', $number)->first();
    }

    /**
     * Let the holder of a scanned QR code or barcode in.
     */
    public function scan(Event $event, User $by, string $code): ScanLog
    {
        return $this->record($event, $by, $code, $this->scanner->resolve($code), fn (Ticket $ticket, CarbonImmutable $now) => $this->scanner->isLiveCode($ticket, $code, $now));
    }

    /**
     * Let the holder of a ticket in after staff confirmed the person, without a code.
     */
    public function confirm(Event $event, User $by, Ticket $ticket): ScanLog
    {
        return $this->record($event, $by, (string) $ticket->number, $ticket, fn () => true);
    }

    /**
     * Lock the ticket before deciding whether to admit the holder. Save the decision and
     * ticket change together so simultaneous scans cannot both check someone in.
     *
     * @param  callable(Ticket, CarbonImmutable): bool  $isCurrentCode
     */
    private function record(Event $event, User $by, string $code, ?Ticket $ticket, callable $isCurrentCode): ScanLog
    {
        return DB::transaction(function () use ($event, $by, $code, $ticket, $isCurrentCode) {
            $now = CarbonImmutable::now();
            $ticket = $ticket ? Ticket::withTrashed()->whereKey($ticket->id)->with('event')->lockForUpdate()->first() : null;

            $result = match (true) {
                $event->hasEnded($now) => ScanResult::EventEnded,
                $ticket === null => ScanResult::Invalid,
                $ticket->event_id !== $event->id => ScanResult::WrongEvent,
                ! in_array($ticket->status, [TicketStatus::Valid, TicketStatus::Used], true) => ScanResult::Void,
                ! $isCurrentCode($ticket, $now) => ScanResult::Expired,
                default => $this->enter($ticket, $now),
            };

            CheckInRecorded::dispatch($event->ulid);

            return ScanLog::create([
                'event_id' => $event->id,
                'ticket_id' => $ticket?->id,
                'user_id' => $by->id,
                'scanned_code' => mb_substr($code, 0, 255),
                'result' => $result,
                'was_offline' => false,
                'scanned_at' => $now,
                'synced_at' => $now,
            ])->setRelation('ticket', $ticket);
        });
    }

    private function enter(Ticket $ticket, CarbonImmutable $now): ScanResult
    {
        if ($ticket->status === TicketStatus::Used) {
            return ScanResult::AlreadyUsed;
        }

        $ticket->update(['status' => TicketStatus::Used, 'checked_in_at' => $now]);

        return ScanResult::Valid;
    }
}
