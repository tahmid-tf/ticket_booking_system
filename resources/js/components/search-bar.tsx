import { router } from '@inertiajs/react';
import { MapPin, Search } from 'lucide-react';
import { useState, type FormEvent } from 'react';
import { useTrans } from '@/hooks/use-trans';
import type { CityOption, SearchFilters } from '@/lib/discovery';
import { cn } from '@/lib/utils';

type SearchBarProps = {
    cities: CityOption[];
    className?: string;
    defaultQuery?: string;
    defaultCity?: string;
    size?: 'md' | 'lg';
    /** Other active filters to keep when searching from the browse page. */
    keep?: SearchFilters;
};

/**
 * Search events by keyword and city. Pass the current filters through keep so changing
 * the search preserves the rest of the browse page selections.
 */
export function SearchBar({ cities, className, defaultQuery = '', defaultCity = '', size = 'md', keep = {} }: SearchBarProps) {
    const { t } = useTrans();
    const [query, setQuery] = useState(defaultQuery);
    const [city, setCity] = useState(defaultCity);

    const submit = (event: FormEvent) => {
        event.preventDefault();
        const filters = { ...keep, q: query.trim() || undefined, city: city || undefined };

        router.get(route('events.index'), Object.fromEntries(Object.entries(filters).filter(([, value]) => value)), { preserveState: true });
    };

    return (
        <form onSubmit={submit} role="search" className={cn('flex w-full items-center gap-1 rounded-2xl border bg-background p-1.5 shadow-sm', className)}>
            <label className="flex min-w-0 flex-1 items-center gap-2 pl-3">
                <Search className="size-5 shrink-0 text-muted-foreground" aria-hidden />
                <span className="sr-only">{t('Search events')}</span>
                <input
                    type="search"
                    value={query}
                    onChange={(e) => setQuery(e.target.value)}
                    placeholder={t('Search concerts, comedy, workshops…')}
                    className={cn('w-full min-w-0 bg-transparent outline-none placeholder:text-muted-foreground', size === 'lg' ? 'h-12 text-base' : 'h-10 text-sm')}
                />
            </label>
            <label className="hidden items-center gap-1.5 border-l pl-3 sm:flex">
                <MapPin className="size-4 text-muted-foreground" aria-hidden />
                <span className="sr-only">{t('City')}</span>
                <select value={city} onChange={(e) => setCity(e.target.value)} className="h-10 bg-transparent pr-2 text-sm outline-none">
                    <option value="">{t('All cities')}</option>
                    {cities.map((option) => (
                        <option key={option.slug} value={option.slug}>
                            {option.name}
                        </option>
                    ))}
                </select>
            </label>
            <button type="submit" className={cn('shrink-0 rounded-xl bg-primary px-5 font-semibold text-primary-foreground hover:bg-primary/90', size === 'lg' ? 'h-12' : 'h-10 text-sm')}>
                {t('Search')}
            </button>
        </form>
    );
}
