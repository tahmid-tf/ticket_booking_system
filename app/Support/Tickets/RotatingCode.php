<?php

namespace App\Support\Tickets;

use App\Models\Ticket;
use Carbon\CarbonInterface;

/**
 * Time-based QR codes for events that turn on rotating codes, so a screenshot
 * stops working within about a minute.
 *
 * Code: "T2.{ulid}.{step}.{signature}", where step counts 30-second windows
 * since the Unix epoch and the signature is an HMAC of the step keyed by a
 * per-ticket key. The holder's phone gets only that per-ticket key; scanners
 * derive it from the event secret, so they can check codes offline.
 */
final class RotatingCode
{
    public const PREFIX = 'T2';

    public const STEP_SECONDS = 30;

    /** Windows either side of now that still pass, to allow for clock drift. */
    public const TOLERANCE_STEPS = 2;

    public const PATTERN = '/^T2\.([0-9a-z]{26})\.(\d{1,12})\.([0-9a-f]{16})$/i';

    public static function key(string $ulid, string $eventSecret): string
    {
        return hash_hmac('sha256', 'rot:'.strtolower($ulid), $eventSecret);
    }

    public static function step(CarbonInterface $at): int
    {
        return intdiv($at->getTimestamp(), self::STEP_SECONDS);
    }

    public static function payload(Ticket $ticket, CarbonInterface $at): string
    {
        $step = self::step($at);
        $key = self::key($ticket->ulid, $ticket->event->ticket_secret);

        return implode('.', [self::PREFIX, $ticket->ulid, $step, self::sign($key, $step)]);
    }

    public static function sign(string $key, int $step): string
    {
        return substr(hash_hmac('sha256', (string) $step, $key), 0, 16);
    }

    /**
     * Split a rotating code into its ULID, step and signature.
     *
     * @return array{ulid: string, step: int, signature: string}|null
     */
    public static function parse(string $code): ?array
    {
        if (preg_match(self::PATTERN, trim($code), $matches) !== 1) {
            return null;
        }

        return ['ulid' => strtolower($matches[1]), 'step' => (int) $matches[2], 'signature' => strtolower($matches[3])];
    }

    public static function isAuthentic(Ticket $ticket, int $step, string $signature): bool
    {
        return hash_equals(self::sign(self::key($ticket->ulid, $ticket->event->ticket_secret), $step), $signature);
    }

    public static function isCurrent(int $step, CarbonInterface $at): bool
    {
        return abs($step - self::step($at)) <= self::TOLERANCE_STEPS;
    }
}
