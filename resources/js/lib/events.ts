/**
 * Types for the organizer event wizard (App\Support\Events\EventEditorProps).
 * Money is paisa; local times are "YYYY-MM-DDTHH:mm" in Asia/Dhaka.
 */

export type EventStatus = 'draft' | 'in_review' | 'published' | 'cancelled' | 'ended';

export type WizardStep = 'basics' | 'schedule' | 'tickets' | 'publish';

export const WIZARD_STEPS: WizardStep[] = ['basics', 'schedule', 'tickets', 'publish'];

export interface SeatZone {
    key: string;
    name: string;
    color: string;
    seats?: number;
}

export interface SeatMapSummary {
    id: number;
    label: string;
    seat_count: number;
    zones: SeatZone[];
}

export interface VenueOption {
    id: number;
    name: string;
    address: string;
    city_id: number;
    latitude: number | null;
    longitude: number | null;
    map_place: string | null;
    map_url: string | null;
    capacity: number | null;
    is_own: boolean;
    seat_maps: SeatMapSummary[];
}

export interface CityOption {
    id: number;
    name: string;
    latitude: number | null;
    longitude: number | null;
}

export interface TicketTypeForm {
    id: number | null;
    /** React key of a row added in this visit. */
    key?: string;
    name: string;
    description: string | null;
    price: number;
    /** What a buyer pays for the saved price, booking fee included. */
    buyer_price?: number;
    /** What is added to the saved price to reach buyer_price. All zero when the organizer absorbs the fees. */
    fees?: { gateway: number; gateway_bps: number | null; service: number; rounding: number };
    quantity: number;
    quantity_sold?: number;
    min_per_order: number;
    max_per_order: number;
    is_seated: boolean;
    price_zone: string | null;
    /** Not editable here: buyers never see a hidden type. */
    is_hidden?: boolean;
}

export interface PromoCodeForm {
    id: number | null;
    /** React key of a row added in this visit. */
    key?: string;
    code: string;
    discount_type: 'percent' | 'fixed';
    discount_value: number;
    max_uses: number | null;
    uses?: number;
}

export interface EditorEvent {
    ulid: string;
    slug: string;
    status: EventStatus;
    title: string;
    category_id: number | null;
    summary: string | null;
    description: string | null;
    tags: string[];
    lineup: string[];
    visibility: 'public' | 'unlisted' | 'private';
    cover_url: string | null;
    is_online: boolean;
    venue_id: number | null;
    city_id: number | null;
    starts_at: string | null;
    ends_at: string | null;
    doors_at: string | null;
    seat_map_id: number | null;
    ticket_types: TicketTypeForm[];
    promo_codes: PromoCodeForm[];
    has_sales: boolean;
    review_notes: string | null;
    cancellation_reason: string | null;
    published_at: string | null;
}

export interface ChecklistItem {
    key: string;
    step: WizardStep;
    label: string;
    done: boolean;
}

export interface EditorProps {
    step: WizardStep;
    event: EditorEvent | null;
    checklist: ChecklistItem[];
    canManage?: boolean;
    categories: { id: number; name: string; hue: number }[];
    cities: CityOption[];
    venues: VenueOption[];
}

export const STATUS_BADGE: Record<EventStatus, 'secondary' | 'warning' | 'success' | 'destructive' | 'outline'> = {
    draft: 'secondary',
    in_review: 'warning',
    published: 'success',
    cancelled: 'destructive',
    ended: 'outline',
};

export const STATUS_LABEL: Record<EventStatus, string> = {
    draft: 'Draft',
    in_review: 'In review',
    published: 'Published',
    cancelled: 'Cancelled',
    ended: 'Ended',
};

/** Taka input value (string) → paisa. */
export function takaToPaisa(value: string): number {
    const amount = Number.parseFloat(value);

    return Number.isFinite(amount) ? Math.round(amount * 100) : 0;
}

export function paisaToTaka(paisa: number): string {
    return paisa % 100 === 0 ? String(paisa / 100) : (paisa / 100).toFixed(2);
}

/** Read a nested error ("ticket_types.0.name") from an Inertia form. */
export function fieldError(errors: object, key: string): string | undefined {
    return (errors as Record<string, string | undefined>)[key];
}
