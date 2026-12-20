<?php

namespace App\Enums;

use Filament\Support\Contracts\HasColor;
use Filament\Support\Contracts\HasLabel;

/**
 * Track whether money has reached the buyer. A manual refund can remain pending after the
 * tickets have been voided.
 */
enum RefundStatus: string implements HasColor, HasLabel
{
    case Pending = 'pending';
    case Processing = 'processing';
    case Succeeded = 'succeeded';
    case Failed = 'failed';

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
            self::Pending => __('Waiting for manual refund'),
            self::Processing => __('Processing'),
            self::Succeeded => __('Refunded'),
            self::Failed => __('Failed'),
        };
    }

    public function getColor(): string
    {
        return match ($this) {
            self::Pending => 'warning',
            self::Processing => 'info',
            self::Succeeded => 'success',
            self::Failed => 'danger',
        };
    }
}
