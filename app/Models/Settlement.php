<?php

namespace App\Models;

use App\Enums\SettlementStatus;
use App\Models\Concerns\HasPublicUlid;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * Record the earnings and deductions included in a payout calculation. The last ledger
 * entry marks where the next settlement should begin.
 */
#[Fillable(['organization_id', 'event_id', 'last_ledger_entry_id', 'period_start', 'period_end', 'gross', 'platform_fee', 'gateway_fee', 'vat', 'addons', 'refunds', 'adjustments', 'net', 'status', 'approved_by', 'approved_at'])]
class Settlement extends Model
{
    use HasPublicUlid;

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'status' => SettlementStatus::class,
            'gross' => 'integer',
            'platform_fee' => 'integer',
            'gateway_fee' => 'integer',
            'vat' => 'integer',
            'addons' => 'integer',
            'refunds' => 'integer',
            'adjustments' => 'integer',
            'net' => 'integer',
            'period_start' => 'datetime',
            'period_end' => 'datetime',
            'approved_at' => 'datetime',
        ];
    }

    /**
     * @return BelongsTo<Organization, $this>
     */
    public function organization(): BelongsTo
    {
        return $this->belongsTo(Organization::class);
    }

    /**
     * @return BelongsTo<Event, $this>
     */
    public function event(): BelongsTo
    {
        return $this->belongsTo(Event::class);
    }

    /**
     * @return HasMany<Payout, $this>
     */
    public function payouts(): HasMany
    {
        return $this->hasMany(Payout::class);
    }
}
