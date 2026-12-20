<?php

namespace App\Models;

use App\Enums\PaymentGateway;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;

/**
 * Calculate the fee for a payment method using a percentage in basis points and a fixed
 * amount in paisa.
 */
#[Fillable(['gateway', 'method', 'percent_bps', 'fixed', 'is_active'])]
class GatewayFeeRule extends Model
{
    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'gateway' => PaymentGateway::class,
            'percent_bps' => 'integer',
            'fixed' => 'integer',
            'is_active' => 'boolean',
        ];
    }

    /**
     * Fee in paisa for charging the given amount (rounded half up).
     */
    public function feeFor(int $amount): int
    {
        return intdiv($amount * $this->percent_bps + 5000, 10000) + $this->fixed;
    }
}
