export type Locale = 'en' | 'bn';

export interface User {
    id: number;
    name: string;
    email: string | null;
    phone_verified: boolean;
    two_factor: boolean;
    is_admin: boolean;
    has_organization: boolean;
}

export type ManagerPermission = 'events' | 'refunds' | 'delete_tickets' | 'message_attendees' | 'promo_codes' | 'check_in' | 'gates' | 'scanner_assignments' | 'organization_details';

export interface CurrentOrganization {
    ulid: string;
    name: string;
    logo_url: string | null;
    kyc_status: 'pending' | 'verified' | 'rejected';
    role: 'owner' | 'manager' | 'finance' | 'scanner' | null;
    plan: string | null;
    features: { payouts: boolean; billing: boolean; refunds: boolean };
    /** What this person may change: every permission for owners, the granted ones for managers. */
    permissions: ManagerPermission[];
    pending_deletion_requests: number;
}

export interface Brand {
    name: string;
    tagline: string;
    support_email: string;
    support_phone: string;
}

export interface SharedProps {
    brand: Brand;
    auth: { user: User | null };
    footer_pages: { slug: string; title: string }[];
    impersonating: { name: string } | null;
    realtime: boolean;
    show_pricing: boolean;
    /** Refunds (by hand and when an event is cancelled) are switched on. */
    refunds_enabled: boolean;
    locale: Locale;
    locales: Record<Locale, string>;
    translations: Record<string, string>;
    flash: { success: string | null; error: string | null; info: string | null; status: string | null };
    organization?: CurrentOrganization;
    /** Set while a platform admin works inside this organization. */
    adminMode?: { organization: string } | null;
    [key: string]: unknown;
}

declare module '@inertiajs/core' {
    export interface InertiaConfig {
        sharedPageProps: SharedProps;
    }
}
