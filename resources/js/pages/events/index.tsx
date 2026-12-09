import { Head, router } from '@inertiajs/react';
import { SearchX, SlidersHorizontal } from 'lucide-react';
import { useMemo, type ReactNode } from 'react';
import { EventCard } from '@/components/event-card';
import { SearchBar } from '@/components/search-bar';
import { Button } from '@/components/ui/button';
import { Field, NativeSelect } from '@/components/ui/input';
import { Dialog, DialogContent, DialogTrigger } from '@/components/ui/overlay';
import { EmptyState } from '@/components/ui/primitives';
import { CATEGORIES, CITIES, EVENTS, lowestPrice } from '@/data/mock';
import { useTrans } from '@/hooks/use-trans';
import PublicLayout from '@/layouts/public-layout';
import { cn } from '@/lib/utils';

interface Filters {
    q?: string;
    city?: string;
    category?: string;
    when?: string;
    price?: string;
}

const WHEN = ['today', 'weekend', 'week', 'month'] as const;

function matchesWhen(iso: string, when?: string): boolean {
    if (!when) {
        return true;
    }

    const start = new Date(iso);
    const now = new Date();
    const days = (start.getTime() - now.getTime()) / 86_400_000;

    switch (when) {
        case 'today':
            return start.toDateString() === now.toDateString();
        case 'weekend':
            return days <= 7 && [5, 6].includes(start.getDay());
        case 'week':
            return days <= 7;
        case 'month':
            return days <= 31;
        default:
            return true;
    }
}

export default function EventsIndex({ filters }: { filters: Filters }) {
    const { t } = useTrans();

    const results = useMemo(() => {
        const q = filters.q?.toLowerCase().trim();

        return EVENTS.filter((event) => {
            const price = lowestPrice(event);

            return (
                (!q || `${event.title} ${event.venue} ${event.organizer.name}`.toLowerCase().includes(q)) &&
                (!filters.city || event.city === filters.city) &&
                (!filters.category || event.category === filters.category) &&
                matchesWhen(event.startsAt, filters.when) &&
                (!filters.price || (filters.price === 'free' ? price === 0 : price <= Number(filters.price) * 100))
            );
        }).sort((a, b) => a.startsAt.localeCompare(b.startsAt));
    }, [filters]);

    const apply = (changes: Partial<Filters>) => {
        const next = { ...filters, ...changes };
        const query = Object.fromEntries(Object.entries(next).filter(([, value]) => value));

        router.get(route('events.index'), query, { preserveState: true, preserveScroll: true, replace: true });
    };

    const activeCount = ['city', 'category', 'when', 'price'].filter((key) => filters[key as keyof Filters]).length;

    const filterControls = (
        <div className="grid gap-5">
            <Field label={t('City')} htmlFor="filter-city">
                <NativeSelect id="filter-city" value={filters.city ?? ''} onChange={(e) => apply({ city: e.target.value })}>
                    <option value="">{t('All cities')}</option>
                    {CITIES.map((city) => (
                        <option key={city} value={city}>
                            {t(city)}
                        </option>
                    ))}
                </NativeSelect>
            </Field>
            <Field label={t('Category')} htmlFor="filter-category">
                <NativeSelect id="filter-category" value={filters.category ?? ''} onChange={(e) => apply({ category: e.target.value })}>
                    <option value="">{t('All categories')}</option>
                    {CATEGORIES.map((category) => (
                        <option key={category.id} value={category.id}>
                            {t(category.label)}
                        </option>
                    ))}
                </NativeSelect>
            </Field>
            <Field label={t('Price')} htmlFor="filter-price">
                <NativeSelect id="filter-price" value={filters.price ?? ''} onChange={(e) => apply({ price: e.target.value })}>
                    <option value="">{t('Any price')}</option>
                    <option value="free">{t('Free')}</option>
                    <option value="500">{t('Under ৳500')}</option>
                    <option value="1500">{t('Under ৳1,500')}</option>
                    <option value="3000">{t('Under ৳3,000')}</option>
                </NativeSelect>
            </Field>
        </div>
    );

    return (
        <>
            <Head title={t('Browse events')} />

            <div className="mx-auto max-w-7xl px-4 py-6 sm:py-10">
                <SearchBar defaultQuery={filters.q} defaultCity={filters.city} />

                <div className="mt-4 flex items-center gap-2 overflow-x-auto pb-1 [scrollbar-width:none]">
                    <Dialog>
                        <DialogTrigger asChild>
                            <Button variant="outline" size="sm" className="shrink-0 lg:hidden">
                                <SlidersHorizontal /> {t('Filters')} {activeCount > 0 && `(${activeCount})`}
                            </Button>
                        </DialogTrigger>
                        <DialogContent title={t('Filters')} side="bottom">
                            {filterControls}
                        </DialogContent>
                    </Dialog>
                    {WHEN.map((when) => (
                        <button
                            key={when}
                            type="button"
                            onClick={() => apply({ when: filters.when === when ? undefined : when })}
                            className={cn(
                                'h-9 shrink-0 rounded-full border px-4 text-sm font-medium',
                                filters.when === when ? 'border-primary bg-primary text-primary-foreground' : 'hover:border-foreground/40',
                            )}
                            aria-pressed={filters.when === when}
                        >
                            {t({ today: 'Today', weekend: 'This weekend', week: 'This week', month: 'This month' }[when])}
                        </button>
                    ))}
                </div>

                <div className="mt-8 grid gap-8 lg:grid-cols-[15rem_1fr]">
                    <aside className="hidden lg:block" aria-label={t('Filters')}>
                        <div className="sticky top-24">{filterControls}</div>
                    </aside>

                    <section aria-live="polite">
                        <p className="mb-4 text-sm text-muted-foreground">{t(':count events', { count: results.length })}</p>
                        {results.length > 0 ? (
                            <div className="grid gap-4 sm:grid-cols-2 xl:grid-cols-3">
                                {results.map((event, index) => (
                                    <EventCard key={event.id} event={event} priority={index < 3} />
                                ))}
                            </div>
                        ) : (
                            <EmptyState
                                icon={<SearchX />}
                                title={t('No events match')}
                                body={t('Try another city or date, or clear the filters.')}
                                action={
                                    <Button variant="outline" onClick={() => router.get(route('events.index'))}>
                                        {t('Clear filters')}
                                    </Button>
                                }
                            />
                        )}
                    </section>
                </div>
            </div>
        </>
    );
}

EventsIndex.layout = (page: ReactNode) => <PublicLayout>{page}</PublicLayout>;
