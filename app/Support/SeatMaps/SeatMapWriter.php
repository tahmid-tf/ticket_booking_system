<?php

namespace App\Support\SeatMaps;

use App\Enums\EventStatus;
use App\Models\SeatMap;
use App\Models\Venue;
use Illuminate\Support\Facades\DB;

/**
 * Saves designer layouts and keeps seat_sections and seats in step with them.
 *
 * A seat map used by an event that has left draft is never changed in place,
 * because tickets point at its seats: saving creates the next version instead.
 */
class SeatMapWriter
{
    public function create(Venue $venue, string $name, SeatMapLayout $layout): SeatMap
    {
        return DB::transaction(function () use ($venue, $name, $layout) {
            $seatMap = $venue->seatMaps()->create([
                'name' => $name,
                'version' => 1,
                'layout' => $layout->layout,
            ]);

            $this->writeSeats($seatMap, $layout);

            return $seatMap;
        });
    }

    /**
     * @return SeatMap the saved map: the same one, or a new version
     */
    public function update(SeatMap $seatMap, string $name, SeatMapLayout $layout): SeatMap
    {
        return DB::transaction(function () use ($seatMap, $name, $layout) {
            if ($this->isLocked($seatMap)) {
                $next = $seatMap->venue->seatMaps()->create([
                    'name' => $name,
                    'version' => $seatMap->venue->seatMaps()->withTrashed()->where('name', $name)->max('version') + 1,
                    'layout' => $layout->layout,
                ]);

                $this->writeSeats($next, $layout);

                // Draft events follow the newest version; others keep the seats they sold.
                $seatMap->events()->where('status', EventStatus::Draft)->update(['seat_map_id' => $next->id]);

                return $next;
            }

            $seatMap->update(['name' => $name, 'layout' => $layout->layout]);
            $seatMap->seats()->delete();
            $seatMap->sections()->delete();
            $this->writeSeats($seatMap, $layout);

            return $seatMap;
        });
    }

    /**
     * Whether an event beyond draft relies on this exact map.
     */
    public function isLocked(SeatMap $seatMap): bool
    {
        return $seatMap->events()->where('status', '!=', EventStatus::Draft)->exists();
    }

    /**
     * Map the designer's section IDs to database IDs before inserting seats in batches. The
     * saved seat count includes blocked seats.
     */
    private function writeSeats(SeatMap $seatMap, SeatMapLayout $layout): void
    {
        $sectionIds = [];

        foreach ($layout->layout['sections'] as $order => $section) {
            $sectionIds[$section['id']] = $seatMap->sections()->create([
                'name' => $section['name'],
                'price_zone' => $section['zone'],
                'sort_order' => $order,
            ])->id;
        }

        $now = now();
        $rows = array_map(fn (array $seat) => [
            'seat_section_id' => $sectionIds[$seat['section']],
            'seat_map_id' => $seatMap->id,
            'row' => $seat['row'],
            'number' => $seat['number'],
            'label' => $seat['label'],
            'x' => $seat['x'],
            'y' => $seat['y'],
            'price_zone' => $seat['zone'],
            'is_accessible' => $seat['is_accessible'],
            'is_blocked' => $seat['is_blocked'],
            'created_at' => $now,
            'updated_at' => $now,
        ], $layout->seats());

        foreach (array_chunk($rows, 1000) as $chunk) {
            $seatMap->seats()->insert($chunk);
        }

        $seatMap->update(['seat_count' => count($rows)]);
    }
}
