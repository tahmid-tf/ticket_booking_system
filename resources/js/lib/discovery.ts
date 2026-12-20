/**
 * Keep event cards, location choices and filters in sync with the data returned by
 * EventCatalog.
 */

export type CoverImages = {
    original: string;
    card: string;
    card_2x: string;
    hero: string;
    hero_avif: string | null;
};

export type EventCardData = {
    ulid: string;
    slug: string;
    title: string;
    starts_at: string | null;
    ends_at: string | null;
    venue: string | null;
    city: { slug: string; name: string } | null;
    is_online: boolean;
    category: { slug: string; name: string; hue: number } | null;
    organizer: { name: string; slug: string; verified: boolean };
    cover: CoverImages | null;
    min_price: number | null;
    sold_out: boolean;
    selling_fast: boolean;
    is_seated: boolean;
};

export type CityOption = { slug: string; name: string; latitude: number | null; longitude: number | null };

export type CategoryOption = { slug: string; name: string; hue: number };

export type CategoryCount = CategoryOption & { count: number };

export type DiscoveryOptions = { cities: CityOption[]; categories: CategoryOption[] };

export type SearchFilters = {
    q?: string;
    city?: string;
    category?: string;
    when?: string;
    from?: string;
    to?: string;
    price?: string;
    online?: string;
};

export const DEFAULT_HUE = 345;
