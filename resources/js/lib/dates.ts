import type { Locale } from '@/types';

const TIMEZONE = 'Asia/Dhaka';

function intl(locale: Locale): string {
    return locale === 'bn' ? 'bn-BD' : 'en-GB';
}

export function formatEventDate(iso: string, locale: Locale): string {
    return new Intl.DateTimeFormat(intl(locale), { weekday: 'short', day: 'numeric', month: 'short', timeZone: TIMEZONE }).format(new Date(iso));
}

export function formatTime(iso: string, locale: Locale): string {
    return new Intl.DateTimeFormat(intl(locale), { hour: 'numeric', minute: '2-digit', hour12: true, timeZone: TIMEZONE }).format(new Date(iso));
}

export function dateParts(iso: string, locale: Locale): { day: string; month: string } {
    const date = new Date(iso);

    return {
        day: new Intl.DateTimeFormat(intl(locale), { day: 'numeric', timeZone: TIMEZONE }).format(date),
        month: new Intl.DateTimeFormat(intl(locale), { month: 'short', timeZone: TIMEZONE }).format(date),
    };
}

export function formatLongDate(iso: string, locale: Locale): string {
    return new Intl.DateTimeFormat(intl(locale), { day: 'numeric', month: 'short', year: 'numeric', timeZone: TIMEZONE }).format(new Date(iso));
}
