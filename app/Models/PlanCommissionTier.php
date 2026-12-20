<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Set the commission rate for an attendance range on a plan. Event pricing uses capacity
 * to choose the tier across orders of different sizes.
 */
#[Fillable(['plan_id', 'min_attendees', 'max_attendees', 'commission_bps'])]
class PlanCommissionTier extends Model
{
    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'min_attendees' => 'integer',
            'max_attendees' => 'integer',
            'commission_bps' => 'integer',
        ];
    }

    /**
     * @return BelongsTo<Plan, $this>
     */
    public function plan(): BelongsTo
    {
        return $this->belongsTo(Plan::class);
    }
}
