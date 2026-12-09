<?php

namespace App\Enums;

enum PaymentGateway: string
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
}
