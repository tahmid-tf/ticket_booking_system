<?php

namespace App\Models;

use App\Support\Discovery\EventCatalog;
use Database\Factories\VenueFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;

/**
 * Store a location and its seat maps. A venue with no organization_id is shared, while an
 * organizer's own venues belong to that organization.
 */
#[Fillable(['city_id', 'organization_id', 'slug', 'name', 'address', 'latitude', 'longitude', 'map_place', 'map_url', 'capacity'])]
class Venue extends Model
{
    /** @use HasFactory<VenueFactory> */
    use HasFactory, SoftDeletes;

    /**
     * Discovery pages cache categories, cities and venues: refresh them after admin edits.
     */
    protected static function booted(): void
    {
        static::saved(fn () => EventCatalog::flush());
        static::deleted(fn () => EventCatalog::flush());
    }

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'latitude' => 'float',
            'longitude' => 'float',
            'capacity' => 'integer',
        ];
    }

    /**
     * @return BelongsTo<City, $this>
     */
    public function city(): BelongsTo
    {
        return $this->belongsTo(City::class);
    }

    /**
     * @return BelongsTo<Organization, $this>
     */
    public function organization(): BelongsTo
    {
        return $this->belongsTo(Organization::class);
    }

    /**
     * @return HasMany<SeatMap, $this>
     */
    public function seatMaps(): HasMany
    {
        return $this->hasMany(SeatMap::class);
    }
}
