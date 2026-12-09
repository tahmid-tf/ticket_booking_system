<?php

namespace App\Enums;

enum LedgerEntryType: string
{
    case Sale = 'sale';
    case PlatformFee = 'platform_fee';
    case GatewayFee = 'gateway_fee';
    case Vat = 'vat';
    case Addon = 'addon';
    case Refund = 'refund';
    case Payout = 'payout';
    case Adjustment = 'adjustment';

    /**
     * @return list<string>
     */
    public static function values(): array
    {
        return array_column(self::cases(), 'value');
    }
}
