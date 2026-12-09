<?php

namespace App\Enums;

use Filament\Support\Contracts\HasLabel;

enum PaymentGateway: string implements HasLabel
{
    case Bkash = 'bkash';
    case Eps = 'eps';
    case Stripe = 'stripe';
    case Free = 'free';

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
            self::Bkash => 'bKash',
            self::Eps => 'EPS',
            self::Stripe => __('Card'),
            self::Free => __('Free'),
        };
    }
}
