import { Link } from '@inertiajs/react';
import { BadgeCheck, Flame, MapPin } from 'lucide-react';
import { Badge } from '@/components/ui/primitives';
import { categoryHue, lowestPrice, type MockEvent } from '@/data/mock';
import { useTrans } from '@/hooks/use-trans';
import { dateParts, formatEventDate, formatTime } from '@/lib/dates';
import { formatMoney } from '@/lib/money';
import { cn } from '@/lib/utils';

/**
 * Generated poster art (no image download), so cards render instantly and
 * look consistent until organizers upload covers in Phase 5.
 */
export function EventPoster({ event, className, size = 'md' }: { event: MockEvent; className?: string; size?: 'md' | 'lg' }) {
    const hue = categoryHue(event.category);

    return (
        <div
            className={cn('relative isolate overflow-hidden', className)}
            style={{
                background: `radial-gradient(120% 90% at 0% 0%, oklch(0.72 0.17 ${hue}) 0%, transparent 60%), radial-gradient(90% 80% at 100% 100%, oklch(0.45 0.2 ${(hue + 50) % 360}) 0%, transparent 65%), oklch(0.28 0.08 ${hue})`,
            }}
            aria-hidden
        >
            <div className="absolute inset-0 opacity-25 mix-blend-overlay [background-image:repeating-linear-gradient(115deg,white_0_1px,transparent_1px_14px)]" />
            <p
                className={cn(
                    'absolute right-4 bottom-3 left-4 font-black leading-[0.95] tracking-tight text-white/95 uppercase drop-shadow-sm',
                    size === 'lg' ? 'text-4xl sm:text-6xl' : 'line-clamp-2 text-2xl',
                )}
            >
                {event.title}
            </p>
        </div>
    );
}

export function PriceTag({ paisa, className, prefix = true }: { paisa: number; className?: string; prefix?: boolean }) {
    const { t, locale } = useTrans();

    return (
        <span className={cn('font-semibold tabular-nums', className)}>
            {paisa === 0 ? t('Free') : prefix ? t('From :price', { price: formatMoney(paisa, { locale }) }) : formatMoney(paisa, { locale })}
        </span>
    );
}

export function EventCard({ event, priority = false }: { event: MockEvent; priority?: boolean }) {
    const { t, locale } = useTrans();
    const { day, month } = dateParts(event.startsAt, locale);

    return (
        <Link
            href={route('events.show', event.slug)}
            prefetch={priority ? 'mount' : 'hover'}
            className="group flex flex-col overflow-hidden rounded-2xl border bg-card transition-shadow hover:shadow-lg focus-visible:ring-2 focus-visible:ring-ring focus-visible:outline-none"
        >
            <div className="relative">
                <EventPoster event={event} className="aspect-[16/10] transition-transform duration-300 group-hover:scale-[1.02]" />
                <div className="absolute top-3 left-3 flex flex-col items-center rounded-xl bg-background/95 px-2.5 py-1.5 leading-none shadow-sm">
                    <span className="text-lg font-bold">{day}</span>
                    <span className="text-[11px] font-semibold text-primary uppercase">{month}</span>
                </div>
                {event.sellingFast && (
                    <Badge className="absolute top-3 right-3" variant="default">
                        <Flame /> {t('Selling fast')}
                    </Badge>
                )}
            </div>
            <div className="flex flex-1 flex-col gap-1.5 p-4">
                <h3 className="line-clamp-2 font-semibold leading-snug group-hover:text-primary">{event.title}</h3>
                <p className="flex items-center gap-1 text-sm text-muted-foreground">
                    <MapPin className="size-3.5 shrink-0" aria-hidden />
                    <span className="truncate">
                        {event.venue}, {t(event.city)}
                    </span>
                </p>
                <p className="text-sm text-muted-foreground">
                    {formatEventDate(event.startsAt, locale)} · {formatTime(event.startsAt, locale)}
                </p>
                <div className="mt-auto flex items-center justify-between pt-3">
                    <PriceTag paisa={lowestPrice(event)} />
                    {event.organizer.verified && (
                        <span className="flex items-center gap-1 text-xs text-muted-foreground">
                            <BadgeCheck className="size-3.5 text-primary" aria-hidden /> {t('Verified')}
                        </span>
                    )}
                </div>
            </div>
        </Link>
    );
}
