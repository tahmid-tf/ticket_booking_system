import { router, usePage } from '@inertiajs/react';
import { Languages } from 'lucide-react';
import type { Locale, SharedProps } from '@/types';
import { cn } from '@/lib/utils';

/**
 * Switch the site between English and Bangla while keeping the current page open.
 */
export function LocaleSwitcher({ className }: { className?: string }) {
    const { locale, locales } = usePage<SharedProps>().props;
    const next = (Object.keys(locales) as Locale[]).find((code) => code !== locale) ?? 'en';

    return (
        <button
            type="button"
            onClick={() => router.post(route('locale.update', next), {}, { preserveScroll: true })}
            className={cn(
                'inline-flex h-9 items-center gap-1.5 rounded-lg px-3 text-sm font-medium text-muted-foreground hover:bg-muted hover:text-foreground',
                className,
            )}
            aria-label={`Switch language to ${locales[next]}`}
        >
            <Languages className="size-4" aria-hidden />
            {locales[next]}
        </button>
    );
}
