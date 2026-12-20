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

/** Start and end in one line. The end repeats the date only when it is on another day. */
export function formatDateRange(startsAt: string, endsAt: string | null | undefined, locale: Locale): string {
    const moment = (iso: string) => `${formatEventDate(iso, locale)} · ${formatTime(iso, locale)}`;

    if (!endsAt) {
        return moment(startsAt);
    }

    const endsSameDay = formatLongDate(startsAt, locale) === formatLongDate(endsAt, locale);

    return `${moment(startsAt)} – ${endsSameDay ? formatTime(endsAt, locale) : moment(endsAt)}`;
}

/**
 * Format the day and month separately for event cards. Both use Dhaka time so the date
 * matches the event page even for visitors abroad.
 */
export function dateParts(iso: string, locale: Locale): { day: string; month: string } {
    const date = new Date(iso);

    return {
        day: new Intl.DateTimeFormat(intl(locale), { day: 'numeric', timeZone: TIMEZONE }).format(date),
        month: new Intl.DateTimeFormat(intl(locale), { month: 'short', timeZone: TIMEZONE }).format(date),
    };
}

/** Now in Bangladesh, in the format of a datetime-local input, so the two compare as text. */
export function nowForInput(): string {
    return new Intl.DateTimeFormat('sv-SE', { dateStyle: 'short', timeStyle: 'short', timeZone: TIMEZONE }).format(new Date()).replace(' ', 'T');
}

export function formatLongDate(iso: string, locale: Locale): string {
    return new Intl.DateTimeFormat(intl(locale), { day: 'numeric', month: 'short', year: 'numeric', timeZone: TIMEZONE }).format(new Date(iso));
}
