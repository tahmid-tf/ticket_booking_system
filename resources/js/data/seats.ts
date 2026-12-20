import type { TicketType } from '@/data/mock';

export interface Seat {
    id: string;
    row: string;
    number: number;
    x: number;
    y: number;
    zone: TicketType;
    taken: boolean;
}

const ROW_LETTERS = 'ABCDEFGHIJKLMNOPQRST';
export const SEAT_GAP = 26;
export const SEATS_PER_ROW = 18;

/**
 * Build sample seating with the highest-priced zones closest to the stage. Live events use
 * the layout saved in the seat map designer.
 */
export function buildSeats(zones: TicketType[]): Seat[] {
    const ordered = [...zones].sort((a, b) => b.price - a.price);
    const seats: Seat[] = [];
    let row = 0;

    ordered.forEach((zone, zoneIndex) => {
        const rows = zoneIndex === 0 ? 3 : 5;

        for (let r = 0; r < rows; r++, row++) {
            for (let n = 1; n <= SEATS_PER_ROW; n++) {
                const aisle = n > SEATS_PER_ROW / 2 ? 24 : 0;
                const seed = (row * 31 + n * 17) % 11;

                seats.push({
                    id: `${ROW_LETTERS[row]}${n}`,
                    row: ROW_LETTERS[row],
                    number: n,
                    x: 30 + (n - 1) * SEAT_GAP + aisle,
                    y: 110 + row * SEAT_GAP + zoneIndex * 14,
                    zone,
                    taken: zone.remaining === 0 || seed < 3,
                });
            }
        }
    });

    return seats;
}
