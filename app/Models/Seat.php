<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * Identify a place on a specific seat map. Its price zone connects it to the event's
 * seated ticket type, and blocked seats stay off sale.
 */
#[Fillable(['seat_section_id', 'seat_map_id', 'row', 'number', 'label', 'x', 'y', 'price_zone', 'is_accessible', 'is_blocked'])]
class Seat extends Model
{
    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'x' => 'float',
            'y' => 'float',
            'is_accessible' => 'boolean',
            'is_blocked' => 'boolean',
        ];
    }

    /**
     * @return BelongsTo<SeatSection, $this>
     */
    public function section(): BelongsTo
    {
        return $this->belongsTo(SeatSection::class, 'seat_section_id');
    }

    /**
     * @return BelongsTo<SeatMap, $this>
     */
    public function seatMap(): BelongsTo
    {
        return $this->belongsTo(SeatMap::class);
    }

    /**
     * @return HasMany<Ticket, $this>
     */
    public function tickets(): HasMany
    {
        return $this->hasMany(Ticket::class);
    }
}
