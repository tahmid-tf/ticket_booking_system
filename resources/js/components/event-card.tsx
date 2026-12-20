import { Link } from '@inertiajs/react';
import { Armchair, BadgeCheck, Flame, MapPin, Video } from 'lucide-react';
import type { ReactNode } from 'react';
import { Badge } from '@/components/ui/primitives';
import { useTrans } from '@/hooks/use-trans';
import { dateParts, formatDateRange } from '@/lib/dates';
import { DEFAULT_HUE, type CoverImages, type EventCardData } from '@/lib/discovery';
import { formatMoney } from '@/lib/money';
import { cn } from '@/lib/utils';

type PosterProps = {
    title: string;
    hue?: number | null;
    cover?: CoverImages | null;
    className?: string;
    /** sm is a thumbnail: generated art without the title. */
    size?: 'sm' | 'md' | 'lg';
    /** Above-the-fold images load eagerly with high fetch priority (LCP). */
    priority?: boolean;
};

/**
 * The organizer's cover when there is one (responsive WebP, AVIF for the hero),
 * otherwise generated poster art so the layout never waits on a download.
 */
export function EventPoster({ title, hue, cover, className, size = 'md', priority = false }: PosterProps) {
    const tone = hue ?? DEFAULT_HUE;

    return (
        <div
            className={cn('@container relative isolate overflow-hidden bg-muted', className)}
            style={
                cover
                    ? undefined
                    : {
                          background: `radial-gradient(120% 90% at 0% 0%, oklch(0.72 0.17 ${tone}) 0%, transparent 60%), radial-gradient(90% 80% at 100% 100%, oklch(0.45 0.2 ${(tone + 50) % 360}) 0%, transparent 65%), oklch(0.28 0.08 ${tone})`,
                      }
            }
        >
            {cover ? (
                size === 'lg' ? (
                    <picture>
                        {cover.hero_avif && <source type="image/avif" srcSet={cover.hero_avif} />}
                        <source type="image/webp" srcSet={`${cover.card_2x} 800w, ${cover.hero} 1600w`} sizes="(min-width: 1280px) 1248px, 100vw" />
                        <img
                            src={cover.hero}
                            alt=""
                            className="absolute inset-0 size-full object-cover"
                            loading={priority ? 'eager' : 'lazy'}
                            fetchPriority={priority ? 'high' : 'auto'}
                            decoding="async"
                        />
                    </picture>
                ) : (
                    <img
                        src={cover.card}
                        srcSet={`${cover.card} 480w, ${cover.card_2x} 800w`}
                        sizes="(min-width: 1024px) 25vw, (min-width: 640px) 50vw, 18rem"
                        alt=""
                        className="absolute inset-0 size-full object-cover transition-transform duration-300 group-hover:scale-[1.02]"
                        loading={priority ? 'eager' : 'lazy'}
                        fetchPriority={priority ? 'high' : 'auto'}
                        decoding="async"
                    />
                )
            ) : (
                <>
                    <div className="absolute inset-0 opacity-25 mix-blend-overlay [background-image:repeating-linear-gradient(115deg,white_0_1px,transparent_1px_14px)]" aria-hidden />
                    {size !== 'sm' && (
                        <p
                            className={cn(
                                'absolute right-4 bottom-3 left-4 font-black leading-[0.95] tracking-tight text-white/95 uppercase drop-shadow-sm',
                                size === 'lg' ? 'line-clamp-3 text-3xl break-words @md:text-4xl @3xl:text-6xl' : 'line-clamp-2 text-2xl',
                            )}
                            aria-hidden
                        >
                            {title}
                        </p>
                    )}
                </>
            )}
        </div>
    );
}

/**
 * Show zero as free. Use the price prefix for a starting price and omit it when displaying
 * the exact price of one ticket type.
 */
export function PriceTag({ paisa, className, prefix = true }: { paisa: number; className?: string; prefix?: boolean }) {
    const { t, locale } = useTrans();

    return (
        <span className={cn('font-semibold tabular-nums', className)}>
            {paisa === 0 ? t('Free') : prefix ? t('From :price', { price: formatMoney(paisa, { locale }) }) : formatMoney(paisa, { locale })}
        </span>
    );
}

/** The top of an event card: poster with the date on it. Children sit in the top right corner. */
export function EventCardCover({ event, priority = false, children }: { event: EventCardData; priority?: boolean; children?: ReactNode }) {
    const { locale } = useTrans();
    const date = event.starts_at ? dateParts(event.starts_at, locale) : null;

    return (
        <div className="relative">
            <EventPoster title={event.title} hue={event.category?.hue} cover={event.cover} priority={priority} className="aspect-[16/10]" />
            {date && (
                <div className="absolute top-3 left-3 flex flex-col items-center rounded-xl bg-background/95 px-2.5 py-1.5 leading-none shadow-sm">
                    <span className="text-lg font-bold">{date.day}</span>
                    <span className="text-[11px] font-semibold text-primary uppercase">{date.month}</span>
                </div>
            )}
            {children && <div className="absolute top-3 right-3 flex">{children}</div>}
        </div>
    );
}

export function EventPlace({ event }: { event: EventCardData }) {
    const { t } = useTrans();
    const place = event.is_online ? t('Online event') : [event.venue, event.city?.name].filter(Boolean).join(', ');

    return (
        place && (
            <p className="flex items-center gap-1 text-sm text-muted-foreground">
                {event.is_online ? <Video className="size-3.5 shrink-0" aria-hidden /> : <MapPin className="size-3.5 shrink-0" aria-hidden />}
                <span className="truncate">{place}</span>
            </p>
        )
    );
}

/**
 * Link to an event from a listing. Show the lowest available buyer price and give
 * sold-out status priority over the selling-fast label.
 */
export function EventCard({ event, priority = false }: { event: EventCardData; priority?: boolean }) {
    const { t, locale } = useTrans();

    return (
        <Link
            href={route('events.show', event.slug)}
            prefetch="hover"
            className="group flex h-full flex-col overflow-hidden rounded-2xl border bg-card transition-shadow hover:shadow-lg focus-visible:ring-2 focus-visible:ring-ring focus-visible:outline-none"
        >
            <EventCardCover event={event} priority={priority}>
                {event.sold_out ? (
                    <Badge variant="secondary">{t('Sold out')}</Badge>
                ) : (
                    event.selling_fast && (
                        <Badge variant="default">
                            <Flame /> {t('Selling fast')}
                        </Badge>
                    )
                )}
            </EventCardCover>
            <div className="flex flex-1 flex-col gap-1.5 p-4">
                <h3 className="line-clamp-2 font-semibold leading-snug group-hover:text-primary">{event.title}</h3>
                <EventPlace event={event} />
                {event.starts_at && (
                    <p className="text-sm text-muted-foreground">{formatDateRange(event.starts_at, event.ends_at, locale)}</p>
                )}
                <div className="mt-auto flex items-center justify-between gap-2 pt-3">
                    {event.min_price !== null ? <PriceTag paisa={event.min_price} /> : <span className="text-sm text-muted-foreground">{t('Sold out')}</span>}
                    <span className="flex items-center gap-2 text-xs text-muted-foreground">
                        {event.is_seated && <Armchair className="size-3.5" aria-label={t('Reserved seating')} />}
                        {event.organizer.verified && (
                            <span className="flex items-center gap-1">
                                <BadgeCheck className="size-3.5 text-primary" aria-hidden /> {t('Verified')}
                            </span>
                        )}
                    </span>
                </div>
            </div>
        </Link>
    );
}

export function EventCardSkeleton() {
    return (
        <div className="flex flex-col overflow-hidden rounded-2xl border bg-card" aria-hidden>
            <div className="aspect-[16/10] animate-pulse bg-muted" />
            <div className="space-y-2 p-4">
                <div className="h-4 w-4/5 animate-pulse rounded bg-muted" />
                <div className="h-3 w-3/5 animate-pulse rounded bg-muted" />
                <div className="h-3 w-2/5 animate-pulse rounded bg-muted" />
            </div>
        </div>
    );
}
