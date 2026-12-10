/**
 * Types for the organizer event wizard (App\Support\Events\EventEditorProps).
 * Money is paisa; local times are "YYYY-MM-DDTHH:mm" in Asia/Dhaka.
 */
import type { FeeBreakdown, FeeMode } from '@/lib/fees';

export type EventStatus = 'draft' | 'in_review' | 'published' | 'cancelled' | 'ended';

export type WizardStep = 'basics' | 'schedule' | 'tickets' | 'fees' | 'publish';

export const WIZARD_STEPS: WizardStep[] = ['basics', 'schedule', 'tickets', 'fees', 'publish'];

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

export type TransferPolicy = 'allowed' | 'once' | 'disabled';

export interface AddonOption {
    slug: string;
    name: string;
    description: string | null;
    pricing: 'per_event' | 'per_unit';
    price: number;
    unit_label: string | null;
    included: boolean;
}

export interface TicketTypeForm {
    id: number | null;
    name: string;
    description: string | null;
    price: number;
    quantity: number;
    quantity_sold?: number;
    min_per_order: number;
    max_per_order: number;
    sales_start_at: string | null;
    sales_end_at: string | null;
    is_seated: boolean;
    price_zone: string | null;
    is_hidden: boolean;
}

export interface PromoCodeForm {
    id: number | null;
    code: string;
    discount_type: 'percent' | 'fixed';
    discount_value: number;
    max_uses: number | null;
    uses?: number;
    ends_at: string | null;
    is_active: boolean;
}

export type QuestionType = 'text' | 'select' | 'checkbox' | 'phone' | 'email';

export interface QuestionForm {
    id: number | null;
    label: string;
    type: QuestionType;
    options: string[];
    is_required: boolean;
    per_attendee: boolean;
}

export interface SessionForm {
    name: string | null;
    starts_at: string;
    ends_at: string | null;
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
    sessions: SessionForm[];
    seat_map_id: number | null;
    sales_start_at: string | null;
    sales_end_at: string | null;
    requires_attendee_names: boolean;
    requires_phone_otp: boolean;
    max_per_buyer: number | null;
    waiting_room: boolean;
    waiting_room_rate: number;
    requires_id_check: boolean;
    transfer_policy: TransferPolicy;
    rotating_qr: boolean;
    fee_mode: FeeMode;
    uses_pay_per_event: boolean;
    addons: Record<string, number>;
    ticket_types: TicketTypeForm[];
    promo_codes: PromoCodeForm[];
    questions: QuestionForm[];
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

export interface EventFees {
    plan: { slug: string; name: string };
    breakdown: FeeBreakdown;
    plan_cost: number;
    net: number;
}

export interface PlanSummary {
    slug: string;
    name: string;
    commission_bps: number;
    per_ticket_fixed: number;
    per_event_price?: number;
}

export interface EditorProps {
    step: WizardStep;
    event: EditorEvent | null;
    checklist: ChecklistItem[];
    fees: EventFees | null;
    canManage?: boolean;
    categories: { id: number; name: string }[];
    cities: CityOption[];
    venues: VenueOption[];
    addons: AddonOption[];
    plans: { current: PlanSummary | null; pay_per_event: PlanSummary | null };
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
