<?php

namespace App\Enums;

use Filament\Support\Contracts\HasColor;
use Filament\Support\Contracts\HasLabel;

/**
 * Where a finished event stands with its payout.
 */
enum EventPayoutState: string implements HasColor, HasLabel
{
    /** Money is due and nobody asked for it yet. */
    case NotRequested = 'not_requested';

    /** The organizer asked; an admin has to review it. */
    case Requested = 'requested';

    /** The last request was rejected; the organizer can ask again. */
    case Rejected = 'rejected';

    case Paid = 'paid';

    /** Free event, or everything was refunded. */
    case NothingDue = 'nothing_due';

    public function getLabel(): string
    {
        return match ($this) {
            self::NotRequested => __('Not requested'),
            self::Requested => __('Requested'),
            self::Rejected => __('Rejected'),
            self::Paid => __('Paid'),
            self::NothingDue => __('Nothing due'),
        };
    }

    public function getColor(): string
    {
        return match ($this) {
            self::NotRequested => 'info',
            self::Requested => 'warning',
            self::Rejected => 'danger',
            self::Paid => 'success',
            self::NothingDue => 'gray',
        };
    }
}
