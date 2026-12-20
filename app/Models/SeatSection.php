<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * Group seats within a map by section. The section's price zone lets an event price
 * several rows together.
 */
#[Fillable(['seat_map_id', 'name', 'price_zone', 'sort_order'])]
class SeatSection extends Model
{
    /**
     * @return BelongsTo<SeatMap, $this>
     */
    public function seatMap(): BelongsTo
    {
        return $this->belongsTo(SeatMap::class);
    }

    /**
     * @return HasMany<Seat, $this>
     */
    public function seats(): HasMany
    {
        return $this->hasMany(Seat::class);
    }
}
