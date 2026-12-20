<?php

namespace App\Enums;

use Filament\Support\Contracts\HasColor;
use Filament\Support\Contracts\HasLabel;

/**
 * Track one payment attempt. A successful charge can still need a refund if the order was
 * already paid or the tickets are unavailable.
 */
enum PaymentStatus: string implements HasColor, HasLabel
{
    case Initiated = 'initiated';
    case Succeeded = 'succeeded';
    case Failed = 'failed';
    case Cancelled = 'cancelled';
    case Refunded = 'refunded';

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
            self::Initiated => __('Started'),
            self::Succeeded => __('Succeeded'),
            self::Failed => __('Failed'),
            self::Cancelled => __('Cancelled'),
            self::Refunded => __('Refunded'),
        };
    }

    public function getColor(): string
    {
        return match ($this) {
            self::Initiated => 'gray',
            self::Succeeded => 'success',
            self::Failed => 'danger',
            self::Cancelled => 'gray',
            self::Refunded => 'info',
        };
    }
}
