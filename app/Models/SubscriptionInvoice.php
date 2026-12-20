<?php

namespace App\Models;

use App\Enums\InvoiceStatus;
use App\Enums\PaymentGateway;
use App\Models\Concerns\HasPublicUlid;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Record the plan, credit, VAT and amount due for one subscription bill. The invoice
 * keeps its own payment reference and billing dates.
 */
#[Fillable(['number', 'subscription_id', 'organization_id', 'plan_id', 'description', 'subtotal', 'credit', 'vat', 'total', 'status', 'period_start', 'period_end', 'due_at', 'paid_at', 'gateway', 'gateway_reference', 'gateway_txn_id'])]
class SubscriptionInvoice extends Model
{
    use HasPublicUlid;

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'status' => InvoiceStatus::class,
            'gateway' => PaymentGateway::class,
            'subtotal' => 'integer',
            'credit' => 'integer',
            'vat' => 'integer',
            'total' => 'integer',
            'period_start' => 'datetime',
            'period_end' => 'datetime',
            'due_at' => 'datetime',
            'paid_at' => 'datetime',
        ];
    }

    /**
     * @return BelongsTo<Subscription, $this>
     */
    public function subscription(): BelongsTo
    {
        return $this->belongsTo(Subscription::class);
    }

    /**
     * @return BelongsTo<Organization, $this>
     */
    public function organization(): BelongsTo
    {
        return $this->belongsTo(Organization::class);
    }

    /**
     * @return BelongsTo<Plan, $this>
     */
    public function plan(): BelongsTo
    {
        return $this->belongsTo(Plan::class);
    }

    public function isPayable(): bool
    {
        return $this->status === InvoiceStatus::Open && $this->total > 0;
    }

    /**
     * Next sequential number for this year, e.g. INV-2026-000042. Call inside a transaction.
     */
    public static function nextNumber(): string
    {
        $prefix = 'INV-'.now()->format('Y').'-';
        $last = self::query()->where('number', 'like', $prefix.'%')->lockForUpdate()->max('number');

        return $prefix.str_pad((string) ((int) substr((string) $last, strlen($prefix)) + 1), 6, '0', STR_PAD_LEFT);
    }
}
