import type { EventCardData } from '@/lib/discovery';

/**
 * Mock catalogue for Phase 1 screens. Replaced by real Inertia props in Phase 6.
 * Prices are paisa; buyer-facing prices are computed all-in via lib/fees.
 */

export type CategoryId = 'concerts' | 'comedy' | 'festivals' | 'workshops' | 'conferences' | 'campus' | 'sports' | 'theatre';

export const CATEGORIES: { id: CategoryId; label: string; hue: number }[] = [
    { id: 'concerts', label: 'Concerts', hue: 345 },
    { id: 'comedy', label: 'Comedy', hue: 40 },
    { id: 'festivals', label: 'Festivals', hue: 290 },
    { id: 'workshops', label: 'Workshops', hue: 160 },
    { id: 'conferences', label: 'Conferences', hue: 220 },
    { id: 'campus', label: 'University fests', hue: 260 },
    { id: 'sports', label: 'Sports', hue: 120 },
    { id: 'theatre', label: 'Theatre', hue: 15 },
];

export const CITIES = ['Dhaka', 'Chattogram', 'Sylhet', 'Khulna', 'Rajshahi', "Cox's Bazar"];

export interface TicketType {
    id: string;
    name: string;
    description: string;
    price: number;
    /** All-in price the buyer pays (ticket + fees). */
    buyerPrice: number;
    remaining: number;
    maxPerOrder: number;
}

export interface MockEvent {
    id: string;
    slug: string;
    title: string;
    category: CategoryId;
    city: string;
    venue: string;
    address: string;
    startsAt: string;
    doorsAt: string;
    organizer: { name: string; verified: boolean; events: number };
    description: string;
    lineup: string[];
    seated: boolean;
    sellingFast: boolean;
    ticketTypes: TicketType[];
}

/**
 * Rough all-in price for mock screens (Starter 6% + ৳10, bKash 1.5%, whole taka).
 * Real prices come from the server FeeCalculator once events are live (Phase 5).
 */
function mockBuyerPrice(price: number): number {
    if (price === 0) {
        return 0;
    }

    const commission = Math.min(Math.round(price * 0.06) + 1000, 30000);
    const charged = price + commission;

    return Math.ceil((charged + Math.round(charged * 0.015)) / 100) * 100;
}

function tickets(list: Omit<TicketType, 'buyerPrice'>[]): TicketType[] {
    return list.map((t) => ({ ...t, buyerPrice: mockBuyerPrice(t.price) }));
}

/** Dates are generated relative to today so the mock never shows past events. */
function daysFromNow(days: number, hour = 19): string {
    const date = new Date();
    date.setDate(date.getDate() + days);
    date.setHours(hour, 0, 0, 0);

    return date.toISOString();
}

export const EVENTS: MockEvent[] = [
    {
        id: '1',
        slug: 'winter-sound-festival',
        title: 'Winter Sound Festival 2026',
        category: 'festivals',
        city: 'Dhaka',
        venue: 'Army Stadium',
        address: 'Banani, Dhaka 1213',
        startsAt: daysFromNow(4, 16),
        doorsAt: daysFromNow(4, 15),
        organizer: { name: 'Pulse Live BD', verified: true, events: 38 },
        description:
            'Twelve hours of live music across two stages, with food courts, an art market and a silent disco after dark. Gates open at 3 PM. Bring your ticket on your phone; it works offline.',
        lineup: ['Nodi & the Night Owls', 'Paper Boats', 'Static Monsoon', 'Lalbagh Lights', 'DJ Meghla'],
        seated: false,
        sellingFast: true,
        ticketTypes: tickets([
            { id: 'ga', name: 'General admission', description: 'Standing access to both stages', price: 150000, remaining: 412, maxPerOrder: 6 },
            { id: 'vip', name: 'VIP', description: 'Front zone, lounge, fast-track entry', price: 450000, remaining: 38, maxPerOrder: 4 },
            { id: 'student', name: 'Student', description: 'Valid student ID required at gate', price: 90000, remaining: 0, maxPerOrder: 2 },
        ]),
    },
    {
        id: '2',
        slug: 'stand-up-dhaka-live',
        title: 'Stand-up Dhaka: Live Night',
        category: 'comedy',
        city: 'Dhaka',
        venue: 'Shilpakala Academy, National Theatre Hall',
        address: 'Segunbagicha, Dhaka 1000',
        startsAt: daysFromNow(2, 20),
        doorsAt: daysFromNow(2, 19),
        organizer: { name: 'Laugh Factory BD', verified: true, events: 21 },
        description: 'Five of the funniest comics in Bangladesh, one night, all-new material. Bangla and English sets. Ages 16+.',
        lineup: ['Rafi Chowdhury', 'Saqib Ahmed', 'Ruhan Rahman'],
        seated: true,
        sellingFast: true,
        ticketTypes: tickets([
            { id: 'silver', name: 'Silver', description: 'Rows K–T', price: 80000, remaining: 120, maxPerOrder: 6 },
            { id: 'gold', name: 'Gold', description: 'Rows D–J', price: 150000, remaining: 54, maxPerOrder: 6 },
            { id: 'platinum', name: 'Platinum', description: 'Rows A–C', price: 250000, remaining: 9, maxPerOrder: 4 },
        ]),
    },
    {
        id: '3',
        slug: 'product-design-workshop',
        title: 'Product Design Workshop: Figma to Launch',
        category: 'workshops',
        city: 'Dhaka',
        venue: 'BRAC Centre Inn',
        address: 'Mohakhali, Dhaka 1212',
        startsAt: daysFromNow(9, 10),
        doorsAt: daysFromNow(9, 9),
        organizer: { name: 'Design Circle', verified: true, events: 12 },
        description: 'A hands-on, full-day workshop on research, prototyping and design systems. Lunch and certificate included. Bring a laptop.',
        lineup: ['Tasnim Haque', 'Farhan Kabir'],
        seated: false,
        sellingFast: false,
        ticketTypes: tickets([
            { id: 'early', name: 'Early bird', description: 'Limited seats', price: 250000, remaining: 14, maxPerOrder: 2 },
            { id: 'regular', name: 'Regular', description: 'Full-day access', price: 350000, remaining: 40, maxPerOrder: 4 },
        ]),
    },
    {
        id: '4',
        slug: 'ctg-food-carnival',
        title: 'Chattogram Food Carnival',
        category: 'festivals',
        city: 'Chattogram',
        venue: 'MA Aziz Stadium Ground',
        address: 'Nasirabad, Chattogram',
        startsAt: daysFromNow(6, 12),
        doorsAt: daysFromNow(6, 11),
        organizer: { name: 'Port City Events', verified: false, events: 4 },
        description: 'Over 80 food stalls, live cooking battles and kids zone. Entry ticket includes two tasting coupons.',
        lineup: [],
        seated: false,
        sellingFast: false,
        ticketTypes: tickets([{ id: 'entry', name: 'Entry', description: 'Includes 2 tasting coupons', price: 20000, remaining: 1800, maxPerOrder: 10 }]),
    },
    {
        id: '5',
        slug: 'tech-summit-bd',
        title: 'Bangladesh Tech Summit',
        category: 'conferences',
        city: 'Dhaka',
        venue: 'ICCB, Hall 4',
        address: 'Kuril, Dhaka 1229',
        startsAt: daysFromNow(15, 9),
        doorsAt: daysFromNow(15, 8),
        organizer: { name: 'Startup Dhaka', verified: true, events: 9 },
        description: 'Two days of talks on fintech, AI and climate tech, with 60+ speakers and a startup expo.',
        lineup: ['Keynote: Future of payments', 'Panel: Building for 170 million'],
        seated: false,
        sellingFast: false,
        ticketTypes: tickets([
            { id: 'day', name: 'Day pass', description: 'One day of your choice', price: 200000, remaining: 300, maxPerOrder: 5 },
            { id: 'full', name: 'Full pass', description: 'Both days + networking dinner', price: 500000, remaining: 120, maxPerOrder: 5 },
        ]),
    },
    {
        id: '6',
        slug: 'sylhet-campus-fest',
        title: 'Sylhet Campus Cultural Fest',
        category: 'campus',
        city: 'Sylhet',
        venue: 'University Central Field',
        address: 'Kumargaon, Sylhet',
        startsAt: daysFromNow(3, 17),
        doorsAt: daysFromNow(3, 16),
        organizer: { name: 'Campus Cultural Club', verified: true, events: 6 },
        description: 'Band night, dance battle and food stalls. Free for students of the host university with ID; guests need a ticket.',
        lineup: ['Iron Kite', 'Echo Street'],
        seated: false,
        sellingFast: true,
        ticketTypes: tickets([
            { id: 'student', name: 'Host university student', description: 'Show student ID at gate', price: 0, remaining: 500, maxPerOrder: 1 },
            { id: 'guest', name: 'Guest', description: 'General entry', price: 30000, remaining: 220, maxPerOrder: 4 },
        ]),
    },
    {
        id: '7',
        slug: 'dhaka-derby-football',
        title: 'Dhaka Derby: Lalbagh FC vs Motijheel United',
        category: 'sports',
        city: 'Dhaka',
        venue: 'Bangabandhu National Stadium',
        address: 'Motijheel, Dhaka 1000',
        startsAt: daysFromNow(11, 18),
        doorsAt: daysFromNow(11, 16),
        organizer: { name: 'Derby League Ticketing', verified: true, events: 44 },
        description: 'The biggest rivalry in Bangladeshi football. Seated stands; children under 5 enter free on a lap.',
        lineup: [],
        seated: true,
        sellingFast: true,
        ticketTypes: tickets([
            { id: 'gallery', name: 'Gallery', description: 'East & West stands', price: 30000, remaining: 2400, maxPerOrder: 6 },
            { id: 'club', name: 'Club house', description: 'Covered, padded seats', price: 120000, remaining: 180, maxPerOrder: 4 },
        ]),
    },
    {
        id: '8',
        slug: 'coxs-bazar-beach-run',
        title: "Cox's Bazar Sunrise Beach Run",
        category: 'sports',
        city: "Cox's Bazar",
        venue: 'Laboni Beach Point',
        address: "Kolatoli Road, Cox's Bazar",
        startsAt: daysFromNow(20, 6),
        doorsAt: daysFromNow(20, 5),
        organizer: { name: 'Run Bangladesh', verified: true, events: 15 },
        description: '5K and 10K races along the world’s longest natural sea beach. Kit includes T-shirt, medal and breakfast.',
        lineup: [],
        seated: false,
        sellingFast: false,
        ticketTypes: tickets([
            { id: '5k', name: '5K', description: 'Kit + medal', price: 120000, remaining: 340, maxPerOrder: 4 },
            { id: '10k', name: '10K', description: 'Kit + medal + timing chip', price: 180000, remaining: 210, maxPerOrder: 4 },
        ]),
    },
];

export function findEvent(slug: string): MockEvent {
    return EVENTS.find((event) => event.slug === slug) ?? EVENTS[0];
}

export function lowestPrice(event: MockEvent): number {
    return Math.min(...event.ticketTypes.map((t) => t.buyerPrice));
}

export function categoryHue(category: CategoryId): number {
    return CATEGORIES.find((c) => c.id === category)?.hue ?? 345;
}

/**
 * Shape a mock event like a real catalog card (styleguide only).
 */
export function toCard(event: MockEvent): EventCardData {
    return {
        ulid: event.id,
        slug: event.slug,
        title: event.title,
        starts_at: event.startsAt,
        ends_at: null,
        venue: event.venue,
        city: { slug: event.city.toLowerCase(), name: event.city },
        is_online: false,
        category: { slug: event.category, name: event.category, hue: categoryHue(event.category) },
        organizer: { name: event.organizer.name, slug: event.organizer.name.toLowerCase(), verified: event.organizer.verified },
        cover: null,
        min_price: lowestPrice(event),
        sold_out: false,
        selling_fast: event.sellingFast,
        is_seated: event.seated,
    };
}
