<?php

namespace App\Enums;

enum ScanResult: string
{
    case Valid = 'valid';
    case AlreadyUsed = 'already_used';
    case Invalid = 'invalid';
    case WrongEvent = 'wrong_event';
    case Void = 'void';

    /** A stale rotating code, or a static code for an event that rotates them. */
    case Expired = 'expired';

    /** Scanned after the event finished; check-in is closed. */
    case EventEnded = 'event_ended';

    /**
     * @return list<string>
     */
    public static function values(): array
    {
        return array_column(self::cases(), 'value');
    }
}
