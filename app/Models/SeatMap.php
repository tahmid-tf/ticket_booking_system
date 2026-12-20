<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;

/**
 * Keep a version of a venue's layout and the seats generated from it. Events can keep
 * their original seats when the designer saves a new version.
 */
#[Fillable(['venue_id', 'name', 'version', 'layout', 'seat_count'])]
class SeatMap extends Model
{
    use SoftDeletes;

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'layout' => 'array',
            'version' => 'integer',
            'seat_count' => 'integer',
        ];
    }

    /**
     * @return BelongsTo<Venue, $this>
     */
    public function venue(): BelongsTo
    {
        return $this->belongsTo(Venue::class);
    }

    /**
     * @return HasMany<SeatSection, $this>
     */
    public function sections(): HasMany
    {
        return $this->hasMany(SeatSection::class)->orderBy('sort_order');
    }

    /**
     * @return HasMany<Seat, $this>
     */
    public function seats(): HasMany
    {
        return $this->hasMany(Seat::class);
    }

    /**
     * @return HasMany<Event, $this>
     */
    public function events(): HasMany
    {
        return $this->hasMany(Event::class);
    }

    public function label(): string
    {
        return $this->version > 1 ? "{$this->name} (v{$this->version})" : $this->name;
    }
}
