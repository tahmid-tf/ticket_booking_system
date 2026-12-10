<?php

namespace App\Models;

use App\Enums\PaymentGateway;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;

/**
 * Inbound gateway notifications, unique per (gateway, event_id) so a
 * redelivered webhook is recorded once and processed at most once.
 */
#[Fillable(['gateway', 'event_id', 'type', 'payload', 'processed_at', 'error'])]
class PaymentWebhook extends Model
{
    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'gateway' => PaymentGateway::class,
            'payload' => 'encrypted:array',
            'processed_at' => 'datetime',
        ];
    }
}
