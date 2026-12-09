import { router } from '@inertiajs/react';
import { MapPin, Search } from 'lucide-react';
import { useState, type FormEvent } from 'react';
import { CITIES } from '@/data/mock';
import { useTrans } from '@/hooks/use-trans';
import { cn } from '@/lib/utils';

export function SearchBar({ className, defaultQuery = '', defaultCity = '', size = 'md' }: { className?: string; defaultQuery?: string; defaultCity?: string; size?: 'md' | 'lg' }) {
    const { t } = useTrans();
    const [query, setQuery] = useState(defaultQuery);
    const [city, setCity] = useState(defaultCity);

    const submit = (event: FormEvent) => {
        event.preventDefault();
        router.get(route('events.index'), { q: query || undefined, city: city || undefined }, { preserveState: true });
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
                    {CITIES.map((c) => (
                        <option key={c} value={c}>
                            {t(c)}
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
