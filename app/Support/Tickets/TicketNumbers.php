<?php

namespace App\Support\Tickets;

use App\Models\Event;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/**
 * Ticket numbers people can read out, e.g. "DN-01" for the first ticket of
 * "Dhaka Night". They identify a ticket but never prove it: entry needs the QR
 * code, or a staff member who checked the person behind the number.
 */
final class TicketNumbers
{
    private const FALLBACK_PREFIX = 'TK';

    private const MAX_INITIALS = 4;

    /**
     * The event's next number. Locks the event row, so two orders paid at the
     * same moment never share a number.
     */
    public static function next(int $eventId): string
    {
        return DB::transaction(function () use ($eventId) {
            $event = DB::table('events')->where('id', $eventId)->lockForUpdate()->first(['title', 'ticket_prefix', 'last_ticket_number']);
            $prefix = $event->ticket_prefix ?? self::freePrefix($event->title);
            $sequence = $event->last_ticket_number + 1;

            DB::table('events')->where('id', $eventId)->update(['ticket_prefix' => $prefix, 'last_ticket_number' => $sequence]);

            return self::format($prefix, $sequence);
        });
    }

    /**
     * The full number for what staff typed: "DN-01", "dn1", "DN 01" or just "1".
     */
    public static function normalize(Event $event, string $typed): ?string
    {
        if ($event->ticket_prefix === null) {
            return null;
        }

        $pattern = '/^(?:'.preg_quote($event->ticket_prefix, '/').')?[\s-]*0*([1-9]\d{0,7})$/i';

        return preg_match($pattern, trim($typed), $matches) === 1 ? self::format($event->ticket_prefix, (int) $matches[1]) : null;
    }

    /**
     * The initials of a title ("Dhaka Night" gives DN), or the first letters of a single word.
     */
    public static function initials(string $title): string
    {
        $words = array_values(array_filter(
            preg_split('/[^A-Za-z0-9]+/', Str::ascii($title)) ?: [],
            fn (string $word) => preg_match('/^[A-Za-z]/', $word) === 1,
        ));

        $initials = count($words) === 1
            ? substr($words[0], 0, 3)
            : implode('', array_map(fn (string $word) => $word[0], array_slice($words, 0, self::MAX_INITIALS)));

        return $initials === '' ? self::FALLBACK_PREFIX : strtoupper($initials);
    }

    /**
     * Events can share initials, so later ones get DN2, DN3 and so on: a number names one ticket only.
     */
    private static function freePrefix(string $title): string
    {
        $initials = self::initials($title);
        $prefix = $initials;

        for ($suffix = 2; DB::table('events')->where('ticket_prefix', $prefix)->exists(); $suffix++) {
            $prefix = $initials.$suffix;
        }

        return $prefix;
    }

    private static function format(string $prefix, int $sequence): string
    {
        return $prefix.'-'.str_pad((string) $sequence, 2, '0', STR_PAD_LEFT);
    }
}
