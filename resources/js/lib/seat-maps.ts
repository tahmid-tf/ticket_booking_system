/**
 * Seat map designer layout, mirrored by App\Support\SeatMaps\SeatMapLayout.
 */
export type SeatState = 'accessible' | 'blocked' | 'removed';

export type LayoutZone = {
    key: string;
    name: string;
    color: string;
};

export type LayoutSection = {
    id: string;
    name: string;
    zone: string;
    x: number;
    y: number;
    rows: number;
    seats_per_row: number;
    first_row: string;
    first_number: number;
    seat_spacing: number;
    row_spacing: number;
    seats?: Record<string, SeatState>;
};

export type SeatMapLayoutData = {
    width: number;
    height: number;
    stage: { label?: string; x: number; y: number; w: number; h: number } | null;
    zones: LayoutZone[];
    sections: LayoutSection[];
};

export type GeneratedSeat = {
    label: string;
    row: string;
    number: number;
    x: number;
    y: number;
    state: SeatState | null;
};

export const ZONE_COLORS = ['#e11d48', '#7c3aed', '#2563eb', '#0d9488', '#ca8a04', '#ea580c', '#db2777', '#16a34a'];

/** Row label `offset` rows after `first`: A → B … Z → AA. */
export function rowLabel(first: string, offset: number): string {
    let value = 0;

    for (const letter of first) {
        value = value * 26 + (letter.charCodeAt(0) - 64);
    }

    value += offset;
    let label = '';

    while (value > 0) {
        const remainder = (value - 1) % 26;
        label = String.fromCharCode(65 + remainder) + label;
        value = Math.floor((value - 1) / 26);
    }

    return label;
}

/**
 * Generate the seats for the editor preview. Keep row labels and seat numbering consistent
 * with SeatMapLayout on the server.
 */
export function sectionSeats(section: LayoutSection): GeneratedSeat[] {
    const seats: GeneratedSeat[] = [];

    for (let r = 0; r < section.rows; r++) {
        const row = rowLabel(section.first_row || 'A', r);

        for (let s = 0; s < section.seats_per_row; s++) {
            const number = section.first_number + s;
            const label = `${row}${number}`;
            seats.push({ label, row, number, x: section.x + s * section.seat_spacing, y: section.y + r * section.row_spacing, state: section.seats?.[label] ?? null });
        }
    }

    return seats;
}

/**
 * Seat coordinates mark their centers. Extend the section by half the spacing around the
 * outer seats to include the full grid.
 */
export function sectionBounds(section: LayoutSection) {
    return {
        x: section.x - section.seat_spacing / 2,
        y: section.y - section.row_spacing / 2,
        w: section.seats_per_row * section.seat_spacing,
        h: section.rows * section.row_spacing,
    };
}

/**
 * Start the next section after the highest row label already used. Compare length first so
 * AA follows Z.
 */
export function nextRowAfter(sections: LayoutSection[]): string {
    const last = sections.reduce<string | null>((latest, section) => {
        const end = rowLabel(section.first_row, section.rows - 1);

        return latest === null || end.length > latest.length || (end.length === latest.length && end > latest) ? end : latest;
    }, null);

    return last ? rowLabel(last, 1) : 'A';
}

export const EMPTY_LAYOUT: SeatMapLayoutData = {
    width: 1000,
    height: 700,
    stage: { label: 'Stage', x: 300, y: 20, w: 400, h: 50 },
    zones: [{ key: 'standard', name: 'Standard', color: ZONE_COLORS[2] }],
    sections: [],
};
