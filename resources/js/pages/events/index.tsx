import { Head, InfiniteScroll, router } from '@inertiajs/react';
import { SearchX, SlidersHorizontal } from 'lucide-react';
import type { ReactNode } from 'react';
import { EventCard, EventCardSkeleton } from '@/components/event-card';
import { SearchBar } from '@/components/search-bar';
import { Button } from '@/components/ui/button';
import { DatePicker } from '@/components/ui/date-picker';
import { Field, NativeSelect } from '@/components/ui/input';
import { Dialog, DialogContent, DialogTrigger } from '@/components/ui/overlay';
import { EmptyState } from '@/components/ui/primitives';
import { ScrollRow } from '@/components/ui/scroll-row';
import { useTrans } from '@/hooks/use-trans';
import PublicLayout from '@/layouts/public-layout';
import type { CategoryOption, CityOption, EventCardData, SearchFilters } from '@/lib/discovery';
import { cn } from '@/lib/utils';

type Paginated<T> = { data: T[]; next_cursor: string | null };

type EventsIndexProps = {
    filters: SearchFilters;
    events: Paginated<EventCardData>;
    cities: CityOption[];
    categories: CategoryOption[];
};

const WHEN = ['today', 'weekend', 'week', 'month'] as const;

/** `reset` makes a visit partial, so the filters must be requested too or the controls keep showing the old values. */
const RELOADED = ['events', 'filters'];

/**
 * Browse events with filters and load more results without losing the current search.
 */
export default function EventsIndex({ filters, events, cities, categories }: EventsIndexProps) {
    const { t } = useTrans();

    /**
     * Keep preset dates and custom ranges mutually exclusive. Clear the previous date
     * choice before requesting the filtered events.
     */
    const apply = (changes: Partial<SearchFilters>) => {
        const next: SearchFilters = { ...filters, ...changes };

        if (changes.when) {
            delete next.from;
            delete next.to;
        }

        if (changes.from !== undefined || changes.to !== undefined) {
            delete next.when;
        }

        const query = Object.fromEntries(Object.entries(next).filter(([, value]) => value));

        router.get(route('events.index'), query, { preserveState: true, preserveScroll: true, replace: true, only: RELOADED, reset: ['events'] });
    };

    const activeCount = (['city', 'category', 'price', 'online', 'from', 'to'] as const).filter((key) => filters[key]).length;
    const city = cities.find((option) => option.slug === filters.city);
    const category = categories.find((option) => option.slug === filters.category);
    const heading =
        category && city
            ? t(':category in :city', { category: category.name, city: city.name })
            : city
              ? t('Events in :city', { city: city.name })
              : (category?.name ?? (filters.q ? t('Results for “:query”', { query: filters.q }) : t('Browse events')));

    const filterControls = (
        <div className="grid gap-5">
            <Field label={t('City')} htmlFor="filter-city">
                <NativeSelect id="filter-city" value={filters.city ?? ''} onChange={(e) => apply({ city: e.target.value })}>
                    <option value="">{t('All cities')}</option>
                    {cities.map((option) => (
                        <option key={option.slug} value={option.slug}>
                            {option.name}
                        </option>
                    ))}
                </NativeSelect>
            </Field>
            <Field label={t('Category')} htmlFor="filter-category">
                <NativeSelect id="filter-category" value={filters.category ?? ''} onChange={(e) => apply({ category: e.target.value })}>
                    <option value="">{t('All categories')}</option>
                    {categories.map((option) => (
                        <option key={option.slug} value={option.slug}>
                            {option.name}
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
            <fieldset className="grid gap-2">
                <legend className="mb-1.5 text-sm font-medium">{t('Dates')}</legend>
                <div className="flex items-center gap-3">
                    <label htmlFor="filter-from" className="w-10 shrink-0 text-sm text-muted-foreground">
                        {t('From')}
                    </label>
                    <DatePicker id="filter-from" className="flex-1" value={filters.from} placeholder={t('Any date')} onChange={(from) => apply({ from, ...(from && filters.to && filters.to < from ? { to: '' } : {}) })} />
                </div>
                <div className="flex items-center gap-3">
                    <label htmlFor="filter-to" className="w-10 shrink-0 text-sm text-muted-foreground">
                        {t('To')}
                    </label>
                    <DatePicker id="filter-to" className="flex-1" value={filters.to} min={filters.from} placeholder={t('Any date')} onChange={(to) => apply({ to })} />
                </div>
            </fieldset>
            <label className="flex items-center gap-2 text-sm font-medium">
                <input type="checkbox" className="size-4 accent-primary" checked={filters.online === '1'} onChange={(e) => apply({ online: e.target.checked ? '1' : '' })} />
                {t('Online events only')}
            </label>
            {activeCount > 0 && (
                <Button variant="ghost" size="sm" className="justify-self-start" onClick={() => router.get(route('events.index'), filters.q ? { q: filters.q } : {}, { only: RELOADED, reset: ['events'] })}>
                    {t('Clear filters')}
                </Button>
            )}
        </div>
    );

    return (
        <>
            <Head title={heading} />

            <div className="mx-auto max-w-7xl px-4 py-6 sm:py-10">
                <SearchBar cities={cities} defaultQuery={filters.q} defaultCity={filters.city} keep={{ ...filters, q: undefined, city: undefined }} />

                <ScrollRow wrapperClassName="-mx-4 mt-4 sm:mx-0" className="px-4 py-0.5 sm:px-0">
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
                            onClick={() => apply({ when: filters.when === when ? '' : when })}
                            className={cn(
                                'h-9 shrink-0 rounded-full border px-4 text-sm font-medium',
                                filters.when === when ? 'border-primary bg-primary text-primary-foreground' : 'hover:border-foreground/40',
                            )}
                            aria-pressed={filters.when === when}
                        >
                            {t({ today: 'Today', weekend: 'This weekend', week: 'This week', month: 'This month' }[when])}
                        </button>
                    ))}
                </ScrollRow>

                <div className="mt-8 grid gap-8 lg:grid-cols-[15rem_1fr]">
                    <aside className="hidden lg:block" aria-label={t('Filters')}>
                        <div className="sticky top-24">{filterControls}</div>
                    </aside>

                    <section aria-labelledby="results-heading">
                        <h1 id="results-heading" className="mb-4 text-2xl font-bold tracking-tight">
                            {heading}
                        </h1>
                        {events.data.length > 0 ? (
                            <InfiniteScroll
                                data="events"
                                buffer={600}
                                className="grid gap-4 sm:grid-cols-2 xl:grid-cols-3"
                                loading={() => (
                                    <>
                                        <EventCardSkeleton />
                                        <EventCardSkeleton />
                                        <EventCardSkeleton />
                                    </>
                                )}
                            >
                                {events.data.map((event, index) => (
                                    <EventCard key={event.ulid} event={event} priority={index < 3} />
                                ))}
                            </InfiniteScroll>
                        ) : (
                            <EmptyState
                                icon={<SearchX />}
                                title={t('No events match')}
                                body={t('Try another city or date, or clear the filters.')}
                                action={
                                    <Button variant="outline" onClick={() => router.get(route('events.index'), {}, { only: RELOADED, reset: ['events'] })}>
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
