/**
 * Client-side preview of the fee formula in docs/PRODUCT.md.
 * Phase 4 moves the source of truth to App FeeCalculator on the server;
 * this module only powers mock screens until then. All amounts are paisa.
 */

export type PlanId = 'starter' | 'growth' | 'pro';
export type FeeMode = 'pass_on' | 'absorb';

export interface Plan {
    id: PlanId;
    name: string;
    monthly: number;
    rateBps: number;
    perTicketFixed: number;
    perTicketCap: number;
    highlights: string[];
}

export const PLANS: Plan[] = [
    {
        id: 'starter',
        name: 'Starter',
        monthly: 0,
        rateBps: 600,
        perTicketFixed: 1000,
        perTicketCap: 30000,
        highlights: ['Free events: 0% fee', 'General admission tickets', 'Email & SMS tickets', 'Phone scanner app', 'Payout 5 days after event'],
    },
    {
        id: 'growth',
        name: 'Growth',
        monthly: 299900,
        rateBps: 400,
        perTicketFixed: 800,
        perTicketCap: 25000,
        highlights: ['Everything in Starter', 'Seat maps', 'Promo codes', '500 SMS included', '3 team members', 'Payout 3 days after event'],
    },
    {
        id: 'pro',
        name: 'Pro',
        monthly: 999900,
        rateBps: 250,
        perTicketFixed: 500,
        perTicketCap: 20000,
        highlights: ['Everything in Growth', 'Apple & Google Wallet passes', 'Custom branding', 'Waiting room for big drops', 'Weekly payouts', 'Unlimited team'],
    },
];

/** Volume discount on the plan rate, by expected attendees. */
export const ATTENDEE_TIERS = [
    { min: 0, max: 500, discountBps: 0 },
    { min: 501, max: 2000, discountBps: 50 },
    { min: 2001, max: 10000, discountBps: 100 },
    { min: 10001, max: Infinity, discountBps: 150 },
];

/** Placeholder gateway rates; Phase 4 reads gateway_fee_rules. */
export const GATEWAY_RATES_BPS = { bkash: 150, eps: 200, card: 300 } as const;
export type PaymentMethod = keyof typeof GATEWAY_RATES_BPS;

export const VAT_BPS = 1500;

export const ADDONS = {
    seat_map: { label: 'Seat map', price: 150000, perUnit: false },
    sms: { label: 'SMS tickets (per message)', price: 50, perUnit: true },
    featured: { label: 'Featured listing (7 days)', price: 300000, perUnit: false },
    scanners: { label: 'Handheld scanner rental (each)', price: 100000, perUnit: true },
} as const;
export type AddonId = keyof typeof ADDONS;

export interface TicketLine {
    name: string;
    price: number;
    quantity: number;
}

export interface FeeInput {
    plan: Plan;
    tickets: TicketLine[];
    feeMode: FeeMode;
    paymentMix?: Partial<Record<PaymentMethod, number>>;
    addons?: Partial<Record<AddonId, number>>;
}

export interface TicketBreakdown extends TicketLine {
    commissionPerTicket: number;
    gatewayPerTicket: number;
    buyerPrice: number;
}

export interface FeeBreakdown {
    lines: TicketBreakdown[];
    attendees: number;
    gross: number;
    commission: number;
    gatewayFee: number;
    addons: number;
    vat: number;
    buyerTotal: number;
    payout: number;
    effectiveBps: number;
    rateBps: number;
}

const bps = (amount: number, basisPoints: number) => Math.round((amount * basisPoints) / 10000);

export function tierRateBps(plan: Plan, attendees: number): number {
    const tier = ATTENDEE_TIERS.find((t) => attendees >= t.min && attendees <= t.max) ?? ATTENDEE_TIERS[0];

    return Math.max(100, plan.rateBps - tier.discountBps);
}

function blendedGatewayBps(mix: Partial<Record<PaymentMethod, number>> = { bkash: 70, card: 20, eps: 10 }): number {
    const entries = Object.entries(mix) as [PaymentMethod, number][];
    const total = entries.reduce((sum, [, share]) => sum + share, 0) || 1;

    return Math.round(entries.reduce((sum, [method, share]) => sum + GATEWAY_RATES_BPS[method] * share, 0) / total);
}

export function calculateFees({ plan, tickets, feeMode, paymentMix, addons = {} }: FeeInput): FeeBreakdown {
    const attendees = tickets.reduce((sum, t) => sum + t.quantity, 0);
    const rateBps = tierRateBps(plan, attendees);
    const gatewayBps = blendedGatewayBps(paymentMix);

    const lines = tickets.map((ticket): TicketBreakdown => {
        let commissionPerTicket = ticket.price === 0 ? 0 : Math.min(bps(ticket.price, rateBps) + plan.perTicketFixed, plan.perTicketCap);
        const charged = feeMode === 'pass_on' ? ticket.price + commissionPerTicket : ticket.price;
        const gatewayPerTicket = ticket.price === 0 ? 0 : bps(charged, gatewayBps);
        let buyerPrice = feeMode === 'pass_on' ? charged + gatewayPerTicket : ticket.price;

        // Buyers see whole-taka prices; the rounding (under ৳1) goes to the platform fee.
        if (feeMode === 'pass_on' && buyerPrice % 100 !== 0) {
            const rounded = Math.ceil(buyerPrice / 100) * 100;
            commissionPerTicket += rounded - buyerPrice;
            buyerPrice = rounded;
        }

        return { ...ticket, commissionPerTicket, gatewayPerTicket, buyerPrice };
    });

    const gross = lines.reduce((sum, l) => sum + l.price * l.quantity, 0);
    const commission = lines.reduce((sum, l) => sum + l.commissionPerTicket * l.quantity, 0);
    const gatewayFee = lines.reduce((sum, l) => sum + l.gatewayPerTicket * l.quantity, 0);
    const buyerTotal = lines.reduce((sum, l) => sum + l.buyerPrice * l.quantity, 0);

    const addonTotal = (Object.entries(addons) as [AddonId, number][]).reduce((sum, [id, units]) => {
        const addon = ADDONS[id];

        return sum + (addon.perUnit ? addon.price * units : units > 0 ? addon.price : 0);
    }, 0);

    const vat = bps(commission + addonTotal, VAT_BPS);
    const payout = gross - (feeMode === 'absorb' ? commission + gatewayFee : 0) - addonTotal - vat;
    const effectiveBps = gross === 0 ? 0 : Math.round(((gross - payout) / gross) * 10000);

    return { lines, attendees, gross, commission, gatewayFee, addons: addonTotal, vat, buyerTotal, payout, effectiveBps, rateBps };
}

/** Cheapest plan for one event, counting one month of subscription. */
export function recommendPlan(input: Omit<FeeInput, 'plan'>): { plan: Plan; netAfterSubscription: number }[] {
    return PLANS.map((plan) => ({ plan, netAfterSubscription: calculateFees({ ...input, plan }).payout - plan.monthly })).sort(
        (a, b) => b.netAfterSubscription - a.netAfterSubscription,
    );
}

export function formatBps(value: number): string {
    return `${(value / 100).toFixed(value % 100 === 0 ? 0 : 1)}%`;
}
