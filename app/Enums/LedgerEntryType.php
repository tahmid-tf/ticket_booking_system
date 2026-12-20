<?php

namespace App\Enums;

/**
 * Identify why the organizer's balance changed so settlements can separate ticket
 * revenue, fees, refunds and other adjustments.
 */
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
