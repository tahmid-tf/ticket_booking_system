/**
 * Types for the server fee calculator (App\Support\Billing\FeeCalculator),
 * the single source of truth for fees. All amounts are paisa, rates are bps.
 */

export type FeeMode = 'pass_on' | 'absorb';

export interface PlanTier {
    min_attendees: number;
    max_attendees: number | null;
    commission_bps: number;
}

export interface PricingPlan {
    slug: string;
    name: string;
    description: string | null;
    monthly_price: number;
    per_event_price: number | null;
    commission_bps: number;
    per_ticket_fixed: number;
    per_ticket_cap: number | null;
    payout_delay_days: number;
    features: Record<string, boolean | number | null>;
    tiers: PlanTier[];
}

export interface PricingAddon {
    slug: string;
    name: string;
    description: string | null;
    pricing: 'per_event' | 'per_unit';
    price: number;
    unit_label: string | null;
}

export interface TicketLine {
    name: string;
    price: number;
    quantity: number;
}

export interface FeeInput {
    plan: string;
    fee_mode: FeeMode;
    tickets: TicketLine[];
    addons: Record<string, number>;
}

export interface TicketBreakdown extends TicketLine {
    commission_per_ticket: number;
    gateway_per_ticket: number;
    buyer_price: number;
}

export interface FeeBreakdown {
    plan: string;
    fee_mode: FeeMode;
    attendees: number;
    rate_bps: number;
    per_ticket_fixed: number;
    per_ticket_cap: number | null;
    vat_bps: number;
    lines: TicketBreakdown[];
    addon_lines: { slug: string; name: string; quantity: number; total: number }[];
    gross: number;
    commission: number;
    gateway_fee: number;
    addons: number;
    vat: number;
    buyer_total: number;
    payout: number;
    effective_bps: number;
}

export interface PlanComparison {
    plan: string;
    name: string;
    plan_cost: number;
    payout: number;
    net: number;
}

export interface FeeResult {
    breakdown: FeeBreakdown;
    comparison: PlanComparison[];
}

export function formatBps(value: number): string {
    return `${(value / 100).toFixed(value % 100 === 0 ? 0 : 1)}%`;
}

type Translate = (key: string, replacements?: Record<string, string | number>) => string;

/** "৳50 per paid ticket", with the percentage in front when the plan has one. */
export function planRate(t: Translate, plan: { commission_bps: number; per_ticket_fixed: number }, money: (paisa: number) => string): string {
    const fixed = money(plan.per_ticket_fixed);

    return plan.commission_bps === 0 ? t(':fixed per paid ticket', { fixed }) : t(':rate + :fixed per paid ticket', { rate: formatBps(plan.commission_bps), fixed });
}

/**
 * Short, translatable highlights for a plan card, built from its feature flags.
 * Returns [key, replacements] pairs for t().
 */
export function planHighlights(plan: PricingPlan, previous?: PricingPlan): [string, Record<string, string | number>?][] {
    const features = plan.features;
    const items: [string, Record<string, string | number>?][] = [];

    if (previous) {
        items.push(['Everything in :plan', { plan: previous.name }]);
    } else {
        items.push(['Free events: 0% fee'], ['General admission tickets'], ['Email & SMS tickets'], ['Phone scanner app']);
    }

    const added = (key: string) => features[key] && !previous?.features[key];

    if (added('seat_maps')) items.push(['Seat maps']);
    if (added('promo_codes')) items.push(['Promo codes']);
    if (typeof features.sms_included === 'number') items.push([':count SMS included', { count: features.sms_included }]);
    if (added('wallet_passes')) items.push(['Apple & Google Wallet passes']);
    if (added('custom_branding')) items.push(['Custom branding']);
    if (added('waiting_room')) items.push(['Waiting room for big drops']);
    if ('team_members' in features) {
        items.push(features.team_members === null ? ['Unlimited team'] : features.team_members === 1 ? ['1 team member'] : [':count team members', { count: features.team_members as number }]);
    }
    items.push(features.weekly_payouts ? ['Weekly payouts'] : ['Payout :days days after event', { days: plan.payout_delay_days }]);

    return items;
}
