<?php

namespace App\Support\SeatMaps;

use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\ValidationException;

/**
 * The seat map designer's canvas, stored as seat_maps.layout.
 *
 * Sections are blocks of rows × seats. Every seat is generated from its
 * section, so the layout stays small; individual seats can be marked
 * accessible, blocked (never sold) or removed (an aisle or a gap).
 *
 * @phpstan-type Zone array{key: string, name: string, color: string}
 * @phpstan-type Section array{id: string, name: string, zone: string, x: float|int, y: float|int, rows: int, seats_per_row: int, first_row: string, first_number: int, seat_spacing: float|int, row_spacing: float|int, seats?: array<string, string>}
 * @phpstan-type GeneratedSeat array{section: string, row: string, number: string, label: string, x: float, y: float, zone: string, is_accessible: bool, is_blocked: bool}
 */
final class SeatMapLayout
{
    public const MAX_SEATS = 20000;

    public const SEAT_STATES = ['accessible', 'blocked', 'removed'];

    /**
     * @param  array<string, mixed>  $layout
     */
    private function __construct(public readonly array $layout) {}

    /**
     * Validate a layout from the designer.
     *
     * @param  array<string, mixed>  $layout
     *
     * @throws ValidationException
     */
    public static function fromArray(array $layout): self
    {
        $validated = Validator::make($layout, [
            'width' => ['required', 'integer', 'min:200', 'max:5000'],
            'height' => ['required', 'integer', 'min:200', 'max:5000'],
            'stage' => ['nullable', 'array'],
            'stage.label' => ['nullable', 'string', 'max:40'],
            'stage.x' => ['required_with:stage', 'numeric'],
            'stage.y' => ['required_with:stage', 'numeric'],
            'stage.w' => ['required_with:stage', 'numeric', 'min:10'],
            'stage.h' => ['required_with:stage', 'numeric', 'min:10'],
            'zones' => ['required', 'array', 'min:1', 'max:12'],
            'zones.*.key' => ['required', 'string', 'alpha_dash', 'max:30', 'distinct'],
            'zones.*.name' => ['required', 'string', 'max:40'],
            'zones.*.color' => ['required', 'string', 'regex:/^#[0-9a-fA-F]{6}$/'],
            'sections' => ['required', 'array', 'min:1', 'max:50'],
            'sections.*.id' => ['required', 'string', 'max:40', 'distinct'],
            'sections.*.name' => ['required', 'string', 'max:40'],
            'sections.*.zone' => ['required', 'string'],
            'sections.*.x' => ['required', 'numeric'],
            'sections.*.y' => ['required', 'numeric'],
            'sections.*.rows' => ['required', 'integer', 'min:1', 'max:100'],
            'sections.*.seats_per_row' => ['required', 'integer', 'min:1', 'max:200'],
            'sections.*.first_row' => ['required', 'string', 'regex:/^[A-Z]{1,2}$/'],
            'sections.*.first_number' => ['required', 'integer', 'min:0', 'max:999'],
            'sections.*.seat_spacing' => ['required', 'numeric', 'min:10', 'max:100'],
            'sections.*.row_spacing' => ['required', 'numeric', 'min:10', 'max:100'],
            'sections.*.seats' => ['nullable', 'array'],
            'sections.*.seats.*' => ['string', 'in:'.implode(',', self::SEAT_STATES)],
        ], [
            'sections.*.first_row.regex' => __('Row letters must be A–Z or AA–ZZ.'),
        ])->validate();

        $zones = array_column($validated['zones'], 'key');

        foreach ($validated['sections'] as $index => $section) {
            if (! in_array($section['zone'], $zones, true)) {
                throw ValidationException::withMessages(["sections.{$index}.zone" => __('Pick a price zone for :name.', ['name' => $section['name']])]);
            }
        }

        $layout = new self($validated);
        $layout->assertSeatsAreUnique();

        return $layout;
    }

    /**
     * Every sellable or blocked seat, in section and row order.
     *
     * @return list<GeneratedSeat>
     */
    public function seats(): array
    {
        $seats = [];

        foreach ($this->layout['sections'] as $section) {
            $overrides = $section['seats'] ?? [];

            for ($rowIndex = 0; $rowIndex < $section['rows']; $rowIndex++) {
                $row = self::rowLabel($section['first_row'], $rowIndex);

                for ($seatIndex = 0; $seatIndex < $section['seats_per_row']; $seatIndex++) {
                    $number = (string) ($section['first_number'] + $seatIndex);
                    $state = $overrides[$row.$number] ?? null;

                    if ($state === 'removed') {
                        continue;
                    }

                    $seats[] = [
                        'section' => $section['id'],
                        'row' => $row,
                        'number' => $number,
                        'label' => $row.$number,
                        'x' => round($section['x'] + $seatIndex * $section['seat_spacing'], 2),
                        'y' => round($section['y'] + $rowIndex * $section['row_spacing'], 2),
                        'zone' => $section['zone'],
                        'is_accessible' => $state === 'accessible',
                        'is_blocked' => $state === 'blocked',
                    ];
                }
            }
        }

        return $seats;
    }

    /**
     * @return list<string>
     */
    public function zoneKeys(): array
    {
        return array_column($this->layout['zones'], 'key');
    }

    /**
     * Seats that can be sold, per price zone.
     *
     * @return array<string, int>
     */
    public function sellableSeatsByZone(): array
    {
        $counts = array_fill_keys($this->zoneKeys(), 0);

        foreach ($this->seats() as $seat) {
            if (! $seat['is_blocked']) {
                $counts[$seat['zone']]++;
            }
        }

        return $counts;
    }

    /**
     * Row label $offset rows after $first: A → B … Z → AA → AB.
     */
    public static function rowLabel(string $first, int $offset): string
    {
        $value = 0;

        foreach (str_split($first) as $letter) {
            $value = $value * 26 + (ord($letter) - 64);
        }

        $value += $offset;
        $label = '';

        while ($value > 0) {
            $remainder = ($value - 1) % 26;
            $label = chr(65 + $remainder).$label;
            $value = intdiv($value - 1, 26);
        }

        return $label;
    }

    /**
     * Two sections can reuse row names or seat numbers separately. Overlap in both ranges
     * would give different seats the same label.
     */
    private function assertSeatsAreUnique(): void
    {
        $owners = [];
        $total = 0;

        foreach ($this->layout['sections'] as $section) {
            $total += $section['rows'] * $section['seats_per_row'];

            if ($total > self::MAX_SEATS) {
                throw ValidationException::withMessages(['sections' => __('A seat map can have at most :max seats.', ['max' => number_format(self::MAX_SEATS)])]);
            }

            $lastRow = self::rowLabel($section['first_row'], $section['rows'] - 1);

            foreach ($owners as [$name, $firstRow, $endRow, $firstNumber, $endNumber]) {
                $rowsOverlap = self::compareRows($section['first_row'], $endRow) <= 0 && self::compareRows($firstRow, $lastRow) <= 0;
                $numbersOverlap = $section['first_number'] <= $endNumber && $firstNumber <= $section['first_number'] + $section['seats_per_row'] - 1;

                if ($rowsOverlap && $numbersOverlap) {
                    throw ValidationException::withMessages(['sections' => __(':a and :b both have seats with the same row and number. Change the first row or first seat number of one of them.', ['a' => $name, 'b' => $section['name']])]);
                }
            }

            $owners[] = [$section['name'], $section['first_row'], $lastRow, $section['first_number'], $section['first_number'] + $section['seats_per_row'] - 1];
        }
    }

    private static function compareRows(string $a, string $b): int
    {
        return [strlen($a), $a] <=> [strlen($b), $b];
    }
}
