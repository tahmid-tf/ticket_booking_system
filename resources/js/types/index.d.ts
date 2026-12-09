export type Locale = 'en' | 'bn';

export interface User {
    id: number;
    name: string;
    email: string | null;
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
    locale: Locale;
    locales: Record<Locale, string>;
    translations: Record<string, string>;
    flash: { success: string | null; error: string | null };
    [key: string]: unknown;
}

declare module '@inertiajs/core' {
    export interface InertiaConfig {
        sharedPageProps: SharedProps;
    }
}
