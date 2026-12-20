<?php

namespace App\Enums;

use Filament\Support\Contracts\HasColor;
use Filament\Support\Contracts\HasLabel;

/**
 * Track whether a ticket can be used at the gate. A transfer retires the old ticket and
 * creates a replacement for the recipient.
 */
enum TicketStatus: string implements HasColor, HasLabel
{
    case Valid = 'valid';
    case Used = 'used';
    case Void = 'void';
    case Transferred = 'transferred';

    /**
     * @return list<string>
     */
    public static function values(): array
    {
        return array_column(self::cases(), 'value');
    }

    public function getLabel(): string
    {
        return match ($this) {
            self::Valid => __('Valid'),
            self::Used => __('Checked in'),
            self::Void => __('Void'),
            self::Transferred => __('Transferred'),
        };
    }

    public function getColor(): string
    {
        return match ($this) {
            self::Valid => 'success',
            self::Used => 'info',
            self::Void => 'gray',
            self::Transferred => 'gray',
        };
    }
}
