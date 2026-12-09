import { usePage } from '@inertiajs/react';
import type { SharedProps } from '@/types';

/**
 * Translate a key from lang/{locale}.json. Missing keys fall back to the key
 * itself (Laravel's convention), so English source strings work as keys.
 * Placeholders use Laravel's :name syntax.
 */
export function useTrans() {
    const { translations, locale } = usePage<SharedProps>().props;

    const t = (key: string, replacements: Record<string, string | number> = {}): string => {
        let value = translations[key] ?? key;

        for (const [name, replacement] of Object.entries(replacements)) {
            value = value.replaceAll(`:${name}`, String(replacement));
        }

        return value;
    };

    return { t, locale };
}
