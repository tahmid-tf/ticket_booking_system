import { Head, Link, router, usePage } from '@inertiajs/react';
import { AlertTriangle, Armchair, BadgeCheck, CalendarDays, Eye, Info, MapPin, Share2, ShieldCheck, Ticket, Video } from 'lucide-react';
import { useMemo, useState, type ReactNode } from 'react';
import { toast } from 'sonner';
import { EventCard, EventPoster } from '@/components/event-card';
import { GoogleMap } from '@/components/google-map';
import { FollowButton } from '@/components/follow-button';
import { Button, buttonVariants } from '@/components/ui/button';
import { QuantityStepper } from '@/components/ui/controls';
import { Badge, Card } from '@/components/ui/primitives';
import { useTrans } from '@/hooks/use-trans';
import type { SharedProps } from '@/types';
import PublicLayout from '@/layouts/public-layout';
import { formatEventDate, formatLongDate, formatTime } from '@/lib/dates';
import type { CoverImages, EventCardData } from '@/lib/discovery';
import { formatMoney } from '@/lib/money';
import { cn } from '@/lib/utils';

type PublicTicketType = {
    id: number;
    name: string;
    description: string | null;
    buyer_price: number;
    remaining: number;
    min_per_order: number;
    max_per_order: number;
    sold_out: boolean;
    is_seated: boolean;
    on_sale: boolean;
    sales_start_at: string | null;
};

type PublicEvent = {
    ulid: string;
    slug: string;
    title: string;
    summary: string | null;
    description: string | null;
    lineup: string[];
    tags: string[];
    status: 'draft' | 'in_review' | 'published' | 'cancelled' | 'ended';
    starts_at: string | null;
    ends_at: string | null;
    doors_at: string | null;
    sessions: { name: string; starts_at: string; ends_at: string | null }[];
    is_online: boolean;
    venue: { name: string; address: string | null; latitude: number | null; longitude: number | null } | null;
    city: { slug: string; name: string } | null;
    category: { slug: string; name: string; hue: number } | null;
    organizer: { name: string; slug: string; logo_url: string | null; verified: boolean; events_count: number; followers_count: number; is_following: boolean };
    cover: CoverImages | null;
    is_on_sale: boolean;
    waiting_room: { admitted: boolean } | null;
    max_per_buyer: number | null;
    sales_start_at: string | null;
    is_seated: boolean;
    cancellation_reason: string | null;
    ticket_types: PublicTicketType[];
};

/**
 * Show event details and direct buyers to the appropriate ticket selection or waiting room.
 */
export default function EventShow({ event, isPreview, related }: { event: PublicEvent; isPreview: boolean; related: EventCardData[] }) {
    const { t, locale } = useTrans();
    const [quantities, setQuantities] = useState<Record<number, number>>({});

    const selected = useMemo(
        () => event.ticket_types.map((type) => ({ type, quantity: quantities[type.id] ?? 0 })).filter((line) => line.quantity > 0),
        [event, quantities],
    );
    const count = selected.reduce((sum, line) => sum + line.quantity, 0);
    const total = selected.reduce((sum, line) => sum + line.type.buyer_price * line.quantity, 0);
    const purchasable = event.is_on_sale && event.ticket_types.some((type) => type.on_sale && !type.sold_out);
    const buyablePrices = event.ticket_types.filter((type) => type.on_sale && !type.sold_out).map((type) => type.buyer_price);
    const lowestPrice = buyablePrices.length > 0 ? Math.min(...buyablePrices) : null;
    const priceHint = lowestPrice === null ? '' : lowestPrice === 0 ? t('Free') : buyablePrices.every((price) => price === lowestPrice) ? formatMoney(lowestPrice, { locale }) : t('From :price', { price: formatMoney(lowestPrice, { locale }) });
    const place = event.venue ? [event.venue.name, event.venue.address].filter(Boolean).join(', ') : null;

    const closedNotice =
        event.status === 'cancelled'
            ? t('This event has been cancelled.')
            : event.status === 'ended'
              ? t('This event has ended.')
              : !event.is_on_sale && event.sales_start_at
                ? t('Tickets go on sale :date at :time.', { date: formatLongDate(event.sales_start_at, locale), time: formatTime(event.sales_start_at, locale) })
                : !event.is_on_sale && event.status === 'published'
                  ? t('Ticket sales have closed.')
                  : null;

    const [holding, setHolding] = useState(false);
    const hasGeneralAdmission = event.ticket_types.some((type) => !type.is_seated);

    const mustQueue = event.waiting_room !== null && !event.waiting_room.admitted;

    /**
     * Send buyers through the waiting room first when required. With no quantities
     * selected, a seated event opens the map before checkout.
     */
    const checkout = () => {
        if (mustQueue) {
            router.get(route('events.queue', event.slug));
            return;
        }

        if (count === 0 && event.is_seated) {
            router.get(route('events.seats', event.slug));
            return;
        }

        const tickets = Object.fromEntries(selected.map((line) => [line.type.id, line.quantity]));
        router.post(route('checkout.store', event.slug), { tickets }, { onStart: () => setHolding(true), onFinish: () => setHolding(false), preserveScroll: true });
    };

    const share = async () => {
        const data = { title: event.title, url: window.location.href };

        if (navigator.share) {
            await navigator.share(data).catch(() => undefined);
            return;
        }

        await navigator.clipboard.writeText(data.url);
        toast.success(t('Link copied'));
    };

    return (
        <>
            <Head title={event.title} />

            {isPreview && (
                <div className="border-b bg-warning/15 px-4 py-2.5 text-center text-sm font-medium">
                    <Eye className="mr-1.5 inline size-4" aria-hidden />
                    {t('Preview: only your team can see this page until the event is published.')}
                </div>
            )}

            <div className="mx-auto max-w-7xl px-0 sm:px-4 sm:pt-6">
                <EventPoster title={event.title} hue={event.category?.hue} cover={event.cover} size="lg" priority className="aspect-[16/9] sm:aspect-[21/8] sm:rounded-3xl" />
            </div>

            <div className="mx-auto grid max-w-7xl gap-10 px-4 pt-6 pb-32 lg:grid-cols-[1fr_24rem] lg:pb-16">
                <article className="min-w-0">
                    <div className="flex flex-wrap items-center gap-2">
                        {event.category && (
                            <Link href={route('events.index', { category: event.category.slug })} className="rounded-full bg-accent px-3 py-1 text-xs font-semibold text-accent-foreground hover:underline">
                                {event.category.name}
                            </Link>
                        )}
                        {event.is_seated && (
                            <Badge variant="secondary">
                                <Armchair /> {t('Reserved seating')}
                            </Badge>
                        )}
                        {event.is_online && (
                            <Badge variant="secondary">
                                <Video /> {t('Online event')}
                            </Badge>
                        )}
                    </div>
                    <h1 className="mt-3 text-3xl font-bold tracking-tight text-balance sm:text-4xl">{event.title}</h1>
                    {event.summary && <p className="mt-3 text-lg text-muted-foreground">{event.summary}</p>}

                    {closedNotice && (
                        <p className={cn('mt-6 flex items-start gap-2 rounded-2xl p-4 text-sm font-medium', event.status === 'cancelled' ? 'bg-destructive/10 text-destructive' : 'bg-muted')} role="status">
                            <AlertTriangle className="mt-0.5 size-4 shrink-0" aria-hidden />
                            <span>
                                {closedNotice}
                                {event.cancellation_reason && <span className="mt-1 block font-normal">{event.cancellation_reason}</span>}
                            </span>
                        </p>
                    )}

                    <ul className="mt-6 grid gap-4 sm:grid-cols-2">
                        {event.starts_at && (
                            <li className="flex gap-3">
                                <CalendarDays className="mt-0.5 size-5 shrink-0 text-primary" aria-hidden />
                                <div>
                                    <dl className="grid grid-cols-[auto_1fr] gap-x-3 gap-y-1">
                                        <dt className="text-muted-foreground">{t('Starts')}</dt>
                                        <dd className="font-medium">
                                            {formatEventDate(event.starts_at, locale)} · {formatTime(event.starts_at, locale)}
                                        </dd>
                                        {event.ends_at && (
                                            <>
                                                <dt className="text-muted-foreground">{t('Ends')}</dt>
                                                <dd className="font-medium">
                                                    {formatEventDate(event.ends_at, locale)} · {formatTime(event.ends_at, locale)}
                                                </dd>
                                            </>
                                        )}
                                    </dl>
                                    {event.doors_at && <p className="mt-1 text-sm text-muted-foreground">{t('Doors :time', { time: formatTime(event.doors_at, locale) })}</p>}
                                </div>
                            </li>
                        )}
                        <li className="flex gap-3">
                            {event.is_online ? <Video className="mt-0.5 size-5 shrink-0 text-primary" aria-hidden /> : <MapPin className="mt-0.5 size-5 shrink-0 text-primary" aria-hidden />}
                            <div>
                                <p className="font-medium">{event.is_online ? t('Online event') : (event.venue?.name ?? t('Venue to be announced'))}</p>
                                <p className="text-sm text-muted-foreground">{event.is_online ? t('The joining link arrives with your ticket.') : [event.venue?.address, event.city?.name].filter(Boolean).join(', ')}</p>
                            </div>
                        </li>
                    </ul>

                    <div className="mt-6 flex flex-wrap gap-2">
                        <Button variant="outline" size="sm" onClick={share}>
                            <Share2 /> {t('Share')}
                        </Button>
                        {place && (
                            <a
                                className={cn(buttonVariants({ variant: 'outline', size: 'sm' }))}
                                href={
                                    event.venue?.latitude
                                        ? `https://www.google.com/maps/search/?api=1&query=${event.venue.latitude},${event.venue.longitude}`
                                        : `https://www.google.com/maps/search/?api=1&query=${encodeURIComponent(place)}`
                                }
                                target="_blank"
                                rel="noreferrer"
                            >
                                <MapPin /> {t('Directions')}
                            </a>
                        )}
                    </div>

                    {event.sessions.length > 1 && (
                        <section className="mt-10">
                            <h2 className="text-xl font-bold">{t('Schedule')}</h2>
                            <ul className="mt-3 divide-y rounded-2xl border">
                                {event.sessions.map((session) => (
                                    <li key={session.starts_at} className="flex flex-wrap justify-between gap-2 p-4 text-sm">
                                        <span className="font-medium">{session.name}</span>
                                        <span className="text-muted-foreground">
                                            {formatEventDate(session.starts_at, locale)} · {formatTime(session.starts_at, locale)}
                                        </span>
                                    </li>
                                ))}
                            </ul>
                        </section>
                    )}

                    {event.description && (
                        <section className="mt-10">
                            <h2 className="text-xl font-bold">{t('About')}</h2>
                            {/* Sanitised to an allowlist on save (App\Support\RichText). */}
                            <div className="rich-text mt-3 text-muted-foreground" dangerouslySetInnerHTML={{ __html: event.description }} />
                        </section>
                    )}

                    {event.lineup.length > 0 && (
                        <section className="mt-10">
                            <h2 className="text-xl font-bold">{t('Line-up')}</h2>
                            <ul className="mt-3 flex flex-wrap gap-2">
                                {event.lineup.map((name) => (
                                    <li key={name} className="rounded-full bg-muted px-4 py-1.5 text-sm font-medium">
                                        {name}
                                    </li>
                                ))}
                            </ul>
                        </section>
                    )}

                    {event.venue && event.venue.latitude !== null && event.venue.longitude !== null && (
                        <section className="mt-10">
                            <h2 className="text-xl font-bold">{t('Venue')}</h2>
                            <p className="mt-1 text-sm text-muted-foreground">{place}</p>
                            <GoogleMap latitude={event.venue.latitude} longitude={event.venue.longitude} title={t('Map of :venue', { venue: event.venue.name })} className="mt-3 block h-72 w-full rounded-2xl border bg-muted" />
                        </section>
                    )}

                    <section className="mt-10">
                        <h2 className="text-xl font-bold">{t('Organizer')}</h2>
                        <Card className="mt-3 flex flex-wrap items-center gap-4 p-4">
                            <Link href={route('organizers.show', event.organizer.slug)} className="flex min-w-0 flex-1 basis-52 items-center gap-4">
                                {event.organizer.logo_url ? (
                                    <img src={event.organizer.logo_url} alt="" className="size-12 rounded-full object-cover" loading="lazy" width={48} height={48} />
                                ) : (
                                    <div className="grid size-12 shrink-0 place-items-center rounded-full bg-accent text-lg font-bold text-accent-foreground" aria-hidden>
                                        {event.organizer.name.charAt(0)}
                                    </div>
                                )}
                                <div className="min-w-0">
                                    <p className="flex items-center gap-1.5 font-semibold hover:underline">
                                        <span className="truncate">{event.organizer.name}</span>
                                        {event.organizer.verified && <BadgeCheck className="size-4 shrink-0 text-primary" aria-label={t('Verified')} />}
                                    </p>
                                    <p className="text-sm text-muted-foreground">
                                        {t(event.organizer.events_count === 1 ? ':count event hosted' : ':count events hosted', { count: event.organizer.events_count })} · {t(event.organizer.followers_count === 1 ? ':count follower' : ':count followers', { count: event.organizer.followers_count })}
                                    </p>
                                </div>
                            </Link>
                            <FollowButton slug={event.organizer.slug} following={event.organizer.is_following} />
                        </Card>
                    </section>

                    <section className="mt-10 rounded-2xl bg-muted/50 p-5 text-sm">
                        <p className="flex items-center gap-2 font-semibold">
                            <ShieldCheck className="size-4 text-success" aria-hidden /> {t('Our promise')}
                        </p>
                        <p className="mt-2 text-muted-foreground">
                            {t('Prices include all fees.')}
                        </p>
                    </section>
                </article>

                <aside id="tickets" className="scroll-mt-20 lg:sticky lg:top-24 lg:self-start" aria-labelledby="tickets-heading">
                    <Card className="p-5">
                        <h2 id="tickets-heading" className="flex items-center gap-2 text-lg font-bold">
                            <Ticket className="size-5 text-primary" aria-hidden /> {t('Tickets')}
                        </h2>
                        <p className="mt-1 flex items-center gap-1.5 text-xs text-muted-foreground">
                            <Info className="size-3.5" aria-hidden /> {t('Prices include all fees')}
                        </p>
                        {event.max_per_buyer !== null && <p className="mt-1 text-xs text-muted-foreground">{t('Up to :max tickets per buyer.', { max: event.max_per_buyer })}</p>}

                        {event.waiting_room && (
                            <div className="mt-4 rounded-lg border border-primary/30 bg-primary/5 p-4 text-sm">
                                {mustQueue ? (
                                    <>
                                        <p className="font-semibold">{t('High demand: tickets are sold through a queue')}</p>
                                        <p className="mt-1 text-muted-foreground">{t('Join the queue to get your turn. Everyone who joins before sales open gets a random place.')}</p>
                                        <Link href={route('events.queue', event.slug)} className={cn(buttonVariants({ size: 'sm' }), 'mt-3')}>
                                            {t('Join the queue')}
                                        </Link>
                                    </>
                                ) : (
                                    <p className="font-semibold">{t("It's your turn. Choose your tickets before your time runs out.")}</p>
                                )}
                            </div>
                        )}

                        <ul className="mt-4 divide-y">
                            {event.ticket_types.map((type) => {
                                const unavailable = type.sold_out || !type.on_sale;

                                return (
                                    <li key={type.id} className={cn('flex items-center gap-3 py-4', unavailable && 'opacity-60')}>
                                        <div className="min-w-0 flex-1">
                                            <p className="font-semibold">{type.name}</p>
                                            {type.description && <p className="text-sm text-muted-foreground">{type.description}</p>}
                                            <p className="mt-1 font-semibold tabular-nums">{type.buyer_price === 0 ? t('Free') : formatMoney(type.buyer_price, { locale })}</p>
                                            {!unavailable && type.remaining < 50 && <p className="text-xs font-medium text-destructive">{t('Only :count left', { count: type.remaining })}</p>}
                                        </div>
                                        {type.sold_out ? (
                                            <Badge variant="secondary">{t('Sold out')}</Badge>
                                        ) : type.is_seated && type.on_sale ? (
                                            <Link href={route('events.seats', event.slug)} className={cn(buttonVariants({ variant: 'outline', size: 'sm' }))}>
                                                <Armchair /> {t('Pick seats')}
                                            </Link>
                                        ) : !type.on_sale ? (
                                            <Badge variant="secondary">{type.sales_start_at && event.is_on_sale ? t('Soon') : t('Not on sale')}</Badge>
                                        ) : (
                                            <QuantityStepper
                                                label={type.name}
                                                value={quantities[type.id] ?? 0}
                                                max={Math.min(type.max_per_order, type.remaining)}
                                                onChange={(value) => setQuantities((current) => ({ ...current, [type.id]: value }))}
                                            />
                                        )}
                                    </li>
                                );
                            })}
                        </ul>

                        <div className="mt-2 hidden border-t pt-4 lg:block">
                            <div className="flex items-baseline justify-between">
                                <span className="text-sm text-muted-foreground">{t(':count tickets', { count })}</span>
                                <span className="text-xl font-bold tabular-nums">{formatMoney(total, { locale })}</span>
                            </div>
                            <Button size="lg" className="mt-4 w-full" disabled={!purchasable || holding || (count === 0 && !event.is_seated)} onClick={checkout}>
                                {count === 0 && event.is_seated ? t('Choose seats') : holding ? t('Holding your tickets…') : t('Get tickets')}
                            </Button>
                        </div>
                    </Card>
                </aside>
            </div>

            {related.length > 0 && (
                <section className="mx-auto max-w-7xl px-4 pb-32 lg:pb-16" aria-labelledby="related-heading">
                    <h2 id="related-heading" className="mb-4 text-xl font-bold">
                        {t('You might also like')}
                    </h2>
                    <div className="grid gap-4 sm:grid-cols-2 lg:grid-cols-4">
                        {related.map((card) => (
                            <EventCard key={card.ulid} event={card} />
                        ))}
                    </div>
                </section>
            )}

            {purchasable && (
                <div className="fixed inset-x-0 bottom-16 z-30 border-t bg-background/95 p-3 backdrop-blur-md md:bottom-0 lg:hidden">
                    <div className="mx-auto flex max-w-7xl items-center gap-4 px-1">
                        <div className="min-w-0 flex-1">
                            <p className="text-xs text-muted-foreground">{count > 0 ? t(':count tickets', { count }) : t('All-in price')}</p>
                            <p className="text-lg font-bold tabular-nums">{count > 0 ? formatMoney(total, { locale }) : priceHint}</p>
                        </div>
                        {count > 0 ? (
                            <Button size="lg" onClick={checkout} disabled={holding}>
                                {holding ? t('Holding your tickets…') : t('Get tickets')}
                            </Button>
                        ) : event.is_seated && !hasGeneralAdmission ? (
                            <Button size="lg" onClick={checkout}>
                                {t('Choose seats')}
                            </Button>
                        ) : (
                            <a href="#tickets" className={cn(buttonVariants({ size: 'lg' }))}>
                                {t('Select tickets')}
                            </a>
                        )}
                    </div>
                </div>
            )}
        </>
    );
}

EventShow.layout = (page: ReactNode) => <PublicLayout>{page}</PublicLayout>;
