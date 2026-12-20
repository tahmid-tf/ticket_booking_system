import { Head, Link, router, usePage } from '@inertiajs/react';
import { ArrowRight, BadgeCheck, CalendarX, Calculator, LocateFixed, QrCode, ScanLine, Megaphone, ShieldCheck, Wallet, X, Zap } from 'lucide-react';
import { useEffect, useState, type ReactNode } from 'react';
import { toast } from 'sonner';
import { EventCard } from '@/components/event-card';
import { SearchBar } from '@/components/search-bar';
import { buttonVariants } from '@/components/ui/button';
import { EmptyState, SectionHeading } from '@/components/ui/primitives';
import { ScrollRow } from '@/components/ui/scroll-row';
import { useTrans } from '@/hooks/use-trans';
import PublicLayout from '@/layouts/public-layout';
import type { CategoryCount, CategoryOption, CityOption, EventCardData } from '@/lib/discovery';
import { cn } from '@/lib/utils';
import type { SharedProps } from '@/types';

type Feed = {
    featured: EventCardData[];
    this_weekend: EventCardData[];
    near_you: EventCardData[];
    trending: EventCardData[];
    categories: CategoryCount[];
};

type HomeProps = {
    feed: Feed;
    city: { slug: string; name: string } | null;
    cities: CityOption[];
    categories: CategoryOption[];
    banner: Banner | null;
};

type Banner = { id: number; title: string; url: string | null };

const DISMISSED_BANNER_KEY = 'dismissed-banner';

/**
 * Site announcement from the admin. Dismissing hides that banner on this device.
 */
function AnnouncementBanner({ banner }: { banner: Banner }) {
    const { t } = useTrans();
    const [dismissed, setDismissed] = useState(false);

    useEffect(() => {
        setDismissed(window.localStorage.getItem(DISMISSED_BANNER_KEY) === String(banner.id));
    }, [banner.id]);

    if (dismissed) {
        return null;
    }

    const dismiss = () => {
        window.localStorage.setItem(DISMISSED_BANNER_KEY, String(banner.id));
        setDismissed(true);
    };

    const content = (
        <>
            <Megaphone className="size-4 shrink-0" aria-hidden />
            <span className="font-medium">{banner.title}</span>
            {banner.url && <ArrowRight className="size-4 shrink-0" aria-hidden />}
        </>
    );

    return (
        <div className="bg-primary text-primary-foreground" role="region" aria-label={t('Announcement')}>
            <div className="mx-auto flex max-w-7xl items-center gap-3 px-4 py-2.5 text-sm">
                {banner.url === null ? (
                    <p className="flex flex-1 items-center gap-2">{content}</p>
                ) : banner.url.startsWith('/') ? (
                    <Link href={banner.url} className="flex flex-1 items-center gap-2 hover:underline">
                        {content}
                    </Link>
                ) : (
                    <a href={banner.url} target="_blank" rel="noopener noreferrer" className="flex flex-1 items-center gap-2 hover:underline">
                        {content}
                    </a>
                )}
                <button type="button" onClick={dismiss} className="grid size-7 place-items-center rounded-md hover:bg-white/15" aria-label={t('Dismiss announcement')}>
                    <X className="size-4" aria-hidden />
                </button>
            </div>
        </div>
    );
}

function SeeAll({ href }: { href: string }) {
    const { t } = useTrans();

    return (
        <Link href={href} className="flex shrink-0 items-center gap-1 text-sm font-semibold text-primary hover:underline">
            {t('See all')} <ArrowRight className="size-4" aria-hidden />
        </Link>
    );
}

/**
 * Horizontal swipe rail on phones, grid from tablet up.
 */
function EventRail({ events, priorityCount = 0 }: { events: EventCardData[]; priorityCount?: number }) {
    return (
        <div className="-mx-4 flex snap-x snap-mandatory gap-4 overflow-x-auto px-4 pb-2 [scrollbar-width:none] sm:mx-0 sm:grid sm:grid-cols-2 sm:overflow-visible sm:px-0 lg:grid-cols-4">
            {events.map((event, index) => (
                <div key={event.ulid} className="w-72 shrink-0 snap-start sm:w-auto">
                    <EventCard event={event} priority={index < priorityCount} />
                </div>
            ))}
        </div>
    );
}

/**
 * Rank cities with known coordinates by approximate distance. Scale longitude by latitude
 * because a degree of longitude covers less ground farther from the equator.
 */
function nearestCity(cities: CityOption[], latitude: number, longitude: number): CityOption | undefined {
    const distance = (city: CityOption) => (city.latitude! - latitude) ** 2 + ((city.longitude! - longitude) * Math.cos((latitude * Math.PI) / 180)) ** 2;

    return cities.filter((city) => city.latitude !== null && city.longitude !== null).sort((a, b) => distance(a) - distance(b))[0];
}

/**
 * Help visitors find events by city and category. The selected city also applies on their
 * next visit.
 */
export default function Home({ feed, city, cities, banner }: HomeProps) {
    const { t } = useTrans();
    const showPricing = usePage<SharedProps>().props.show_pricing;
    const [locating, setLocating] = useState(false);

    const chooseCity = (slug: string | null) => {
        router.get(route('home'), { city: slug ?? '' }, { preserveScroll: true, only: ['feed', 'city'] });
    };

    /**
     * Find the closest city on the device and send its slug to the site. The browser
     * coordinates stay local.
     */
    const locate = () => {
        if (!('geolocation' in navigator)) {
            toast.error(t('Location is not available on this device.'));
            return;
        }

        setLocating(true);
        navigator.geolocation.getCurrentPosition(
            ({ coords }) => {
                setLocating(false);
                const closest = nearestCity(cities, coords.latitude, coords.longitude);

                if (closest) {
                    chooseCity(closest.slug);
                }
            },
            () => {
                setLocating(false);
                toast.error(t('We could not get your location. Pick a city instead.'));
            },
            { maximumAge: 600_000, timeout: 10_000 },
        );
    };

    const promises = [
        { icon: Wallet, title: t('Every fee shown upfront'), body: t('The price you see is the price you pay. No surprises at checkout.') },
        { icon: QrCode, title: t('Printable QR code'), body: t('Show your ticket on your phone or print it. Each QR code works once at the gate, and any phone can scan it.') },
        { icon: ShieldCheck, title: t('Fair access'), body: t('Purchase limits and verified phones keep scalpers out.') },
    ];

    const lead = feed.featured.length > 0 ? 'featured' : feed.this_weekend.length > 0 ? 'this_weekend' : 'trending';
    const isEmpty = feed.featured.length + feed.this_weekend.length + feed.trending.length + feed.near_you.length === 0;
    const activeCategories = feed.categories.filter((category) => category.count > 0);

    return (
        <>
            <Head title={t('Event tickets in Bangladesh')} />
            {banner && <AnnouncementBanner key={banner.id} banner={banner} />}

            <section className="relative overflow-hidden border-b">
                <div className="absolute inset-0 -z-10 bg-[radial-gradient(60%_80%_at_80%_0%,var(--accent),transparent_70%)]" aria-hidden />
                <div className="mx-auto max-w-7xl px-4 pt-10 pb-12 sm:pt-20 sm:pb-16">
                    <h1 className="max-w-3xl text-4xl font-bold tracking-tight text-balance sm:text-6xl">{t("What's on in Bangladesh")}</h1>
                    <p className="mt-4 max-w-xl text-lg text-muted-foreground">{t('Concerts, comedy, festivals and more. Pay with bKash or card, get your ticket in seconds.')}</p>
                    <SearchBar cities={cities} defaultCity={city?.slug} size="lg" className="mt-8 max-w-3xl" />
                    <ScrollRow wrapperClassName="-mx-4 mt-5 sm:mx-0" className="px-4 py-0.5 sm:px-0" role="group" aria-label={t('Choose your city')}>
                        <button
                            type="button"
                            onClick={locate}
                            disabled={locating}
                            className="flex shrink-0 items-center gap-1.5 rounded-full border bg-background px-4 py-1.5 text-sm font-medium hover:border-primary hover:text-primary disabled:opacity-60"
                        >
                            <LocateFixed className={cn('size-4', locating && 'animate-pulse')} aria-hidden /> {t('Near me')}
                        </button>
                        {cities.map((option) => {
                            const active = city?.slug === option.slug;

                            return (
                                <button
                                    key={option.slug}
                                    type="button"
                                    onClick={() => chooseCity(active ? null : option.slug)}
                                    aria-pressed={active}
                                    className={cn(
                                        'shrink-0 rounded-full border px-4 py-1.5 text-sm font-medium',
                                        active ? 'border-primary bg-primary text-primary-foreground' : 'bg-background hover:border-primary hover:text-primary',
                                    )}
                                >
                                    {option.name}
                                </button>
                            );
                        })}
                    </ScrollRow>
                </div>
            </section>

            <div className="mx-auto max-w-7xl space-y-14 px-4 py-12">
                {isEmpty && (
                    <EmptyState
                        icon={<CalendarX />}
                        title={t('No upcoming events yet')}
                        body={t('New events are added every day. Check back soon, or list your own.')}
                        action={
                            <Link href={route(showPricing ? 'pricing' : 'organizer.register')} className={cn(buttonVariants({ variant: 'outline' }))}>
                                {t('Sell tickets')}
                            </Link>
                        }
                    />
                )}

                {feed.featured.length > 0 && (
                    <section>
                        <SectionHeading title={t('Featured')} action={<SeeAll href={route('events.index')} />} />
                        <EventRail events={feed.featured} priorityCount={lead === 'featured' ? 2 : 0} />
                    </section>
                )}

                {city && (
                    <section>
                        <SectionHeading title={t('Near you in :city', { city: city.name })} action={feed.near_you.length > 0 && <SeeAll href={route('events.index', { city: city.slug })} />} />
                        {feed.near_you.length > 0 ? (
                            <EventRail events={feed.near_you} />
                        ) : (
                            <p className="rounded-2xl border border-dashed p-6 text-sm text-muted-foreground">{t('No upcoming events in :city yet. Try another city.', { city: city.name })}</p>
                        )}
                    </section>
                )}

                {feed.this_weekend.length > 0 && (
                    <section>
                        <SectionHeading title={t('This weekend')} action={<SeeAll href={route('events.index', { when: 'weekend' })} />} />
                        <EventRail events={feed.this_weekend} priorityCount={lead === 'this_weekend' ? 2 : 0} />
                    </section>
                )}

                {activeCategories.length > 0 && (
                    <section>
                        <SectionHeading title={t('Browse by category')} />
                        <ul className="grid grid-cols-2 gap-3 sm:grid-cols-4">
                            {activeCategories.map((category) => (
                                <li key={category.slug}>
                                    <Link
                                        href={route('events.index', { category: category.slug })}
                                        className="flex h-20 flex-col justify-end rounded-2xl p-4 text-white transition-transform hover:-translate-y-0.5"
                                        style={{ background: `linear-gradient(135deg, oklch(0.55 0.17 ${category.hue}), oklch(0.38 0.15 ${(category.hue + 40) % 360}))` }}
                                    >
                                        <span className="font-semibold">{category.name}</span>
                                        <span className="text-xs text-white/85">{t(category.count === 1 ? ':count event' : ':count events', { count: category.count })}</span>
                                    </Link>
                                </li>
                            ))}
                        </ul>
                    </section>
                )}

                {feed.trending.length > 0 && (
                    <section>
                        <SectionHeading title={t('Trending now')} />
                        <EventRail events={feed.trending} priorityCount={lead === 'trending' ? 2 : 0} />
                    </section>
                )}

                <section aria-label={t('Why buy here')}>
                    <ul className="grid gap-4 sm:grid-cols-3">
                        {promises.map(({ icon: Icon, title, body }) => (
                            <li key={title} className="rounded-2xl border bg-card p-6">
                                <Icon className="size-6 text-primary" aria-hidden />
                                <h3 className="mt-4 font-semibold">{title}</h3>
                                <p className="mt-1 text-sm text-muted-foreground">{body}</p>
                            </li>
                        ))}
                    </ul>
                </section>

                <section className="overflow-hidden rounded-3xl bg-foreground text-background">
                    <div className="grid gap-10 p-8 sm:p-12 lg:grid-cols-2 lg:items-center">
                        <div>
                            <p className="text-sm font-semibold tracking-wider text-primary uppercase">{t('For organizers')}</p>
                            <h2 className="mt-3 text-3xl font-bold tracking-tight text-balance sm:text-4xl">{showPricing ? t('Know your payout before you sell a single ticket.') : t('Sell tickets to your next event.')}</h2>
                            <p className="mt-4 text-background/70">
                                {showPricing
                                    ? t('Publish in minutes, see every fee upfront, scan entries offline and get paid fast.')
                                    : t('Publish in minutes, see every fee upfront and check people in with your phone.')}
                            </p>
                            <div className="mt-8 flex flex-wrap gap-3">
                                {showPricing ? (
                                    <Link href={route('pricing')} className={cn(buttonVariants({ size: 'lg' }))}>
                                        <Calculator /> {t('Calculate my payout')}
                                    </Link>
                                ) : (
                                    <Link href={route('organizer.register')} className={cn(buttonVariants({ size: 'lg' }))}>
                                        {t('Start selling')}
                                    </Link>
                                )}
                                <Link href={route('organizer.dashboard')} className={cn(buttonVariants({ size: 'lg', variant: 'ghost' }), 'text-background hover:bg-background/10 hover:text-background')}>
                                    {t('See the dashboard')}
                                </Link>
                            </div>
                        </div>
                        <ul className="grid gap-3 sm:grid-cols-2">
                            {[
                                { icon: Zap, label: t('Live in 10 minutes') },
                                showPricing ? { icon: BadgeCheck, label: t('Public, fair pricing') } : { icon: QrCode, label: t('Printable QR tickets') },
                                { icon: ScanLine, label: t('Check-in with any phone') },
                                showPricing ? { icon: Wallet, label: t('Payouts in days, not weeks') } : { icon: BadgeCheck, label: t('Promo codes') },
                            ].map(({ icon: Icon, label }) => (
                                <li key={label} className="flex items-center gap-3 rounded-2xl bg-background/5 p-4 ring-1 ring-background/10">
                                    <Icon className="size-5 text-primary" aria-hidden />
                                    <span className="font-medium">{label}</span>
                                </li>
                            ))}
                        </ul>
                    </div>
                </section>
            </div>
        </>
    );
}

Home.layout = (page: ReactNode) => <PublicLayout>{page}</PublicLayout>;
