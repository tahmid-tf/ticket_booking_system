import { Head, router } from '@inertiajs/react';
import { Armchair, BadgeCheck, CalendarDays, Clock, Info, MapPin, Share2, ShieldCheck, Ticket } from 'lucide-react';
import { useMemo, useState, type ReactNode } from 'react';
import { toast } from 'sonner';
import { EventPoster } from '@/components/event-card';
import { Button, buttonVariants } from '@/components/ui/button';
import { QuantityStepper } from '@/components/ui/controls';
import { Badge, Card } from '@/components/ui/primitives';
import { findEvent } from '@/data/mock';
import { useTrans } from '@/hooks/use-trans';
import PublicLayout from '@/layouts/public-layout';
import { formatEventDate, formatTime } from '@/lib/dates';
import { formatMoney } from '@/lib/money';
import { cn } from '@/lib/utils';

export default function EventShow({ slug }: { slug: string }) {
    const { t, locale } = useTrans();
    const event = findEvent(slug);
    const [quantities, setQuantities] = useState<Record<string, number>>({});

    const selected = useMemo(
        () => event.ticketTypes.map((type) => ({ type, quantity: quantities[type.id] ?? 0 })).filter((line) => line.quantity > 0),
        [event, quantities],
    );
    const count = selected.reduce((sum, line) => sum + line.quantity, 0);
    const total = selected.reduce((sum, line) => sum + line.type.buyerPrice * line.quantity, 0);

    const checkout = () => {
        const tickets = Object.fromEntries(selected.map((line) => [line.type.id, line.quantity]));
        router.get(route(event.seated ? 'events.seats' : 'checkout.show', event.slug), { tickets });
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
            <Head title={event.title}>
                <meta name="description" content={event.description} />
            </Head>

            <div className="mx-auto max-w-7xl px-0 sm:px-4 sm:pt-6">
                <EventPoster event={event} size="lg" className="aspect-[16/9] sm:aspect-[21/8] sm:rounded-3xl" />
            </div>

            <div className="mx-auto grid max-w-7xl gap-10 px-4 pt-6 pb-32 lg:grid-cols-[1fr_24rem] lg:pb-16">
                <article className="min-w-0">
                    <div className="flex flex-wrap items-center gap-2">
                        {event.sellingFast && <Badge>{t('Selling fast')}</Badge>}
                        {event.seated && (
                            <Badge variant="secondary">
                                <Armchair /> {t('Reserved seating')}
                            </Badge>
                        )}
                    </div>
                    <h1 className="mt-3 text-3xl font-bold tracking-tight text-balance sm:text-4xl">{event.title}</h1>

                    <ul className="mt-6 grid gap-4 sm:grid-cols-2">
                        <li className="flex gap-3">
                            <CalendarDays className="mt-0.5 size-5 shrink-0 text-primary" aria-hidden />
                            <div>
                                <p className="font-medium">{formatEventDate(event.startsAt, locale)}</p>
                                <p className="text-sm text-muted-foreground">
                                    {formatTime(event.startsAt, locale)} · {t('Doors :time', { time: formatTime(event.doorsAt, locale) })}
                                </p>
                            </div>
                        </li>
                        <li className="flex gap-3">
                            <MapPin className="mt-0.5 size-5 shrink-0 text-primary" aria-hidden />
                            <div>
                                <p className="font-medium">{event.venue}</p>
                                <p className="text-sm text-muted-foreground">{event.address}</p>
                            </div>
                        </li>
                    </ul>

                    <div className="mt-6 flex flex-wrap gap-2">
                        <Button variant="outline" size="sm" onClick={share}>
                            <Share2 /> {t('Share')}
                        </Button>
                        <a
                            className={cn(buttonVariants({ variant: 'outline', size: 'sm' }))}
                            href={`https://www.google.com/maps/search/?api=1&query=${encodeURIComponent(`${event.venue}, ${event.address}`)}`}
                            target="_blank"
                            rel="noreferrer"
                        >
                            <MapPin /> {t('Directions')}
                        </a>
                    </div>

                    <section className="mt-10">
                        <h2 className="text-xl font-bold">{t('About')}</h2>
                        <p className="mt-3 leading-relaxed text-muted-foreground">{event.description}</p>
                    </section>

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

                    <section className="mt-10">
                        <h2 className="text-xl font-bold">{t('Organizer')}</h2>
                        <Card className="mt-3 flex items-center gap-4 p-4">
                            <div className="grid size-12 place-items-center rounded-full bg-accent text-lg font-bold text-accent-foreground">{event.organizer.name.charAt(0)}</div>
                            <div className="min-w-0">
                                <p className="flex items-center gap-1.5 font-semibold">
                                    {event.organizer.name}
                                    {event.organizer.verified && <BadgeCheck className="size-4 text-primary" aria-label={t('Verified')} />}
                                </p>
                                <p className="text-sm text-muted-foreground">{t(':count events hosted', { count: event.organizer.events })}</p>
                            </div>
                        </Card>
                    </section>

                    <section className="mt-10 rounded-2xl bg-muted/50 p-5 text-sm">
                        <p className="flex items-center gap-2 font-semibold">
                            <ShieldCheck className="size-4 text-success" aria-hidden /> {t('Our promise')}
                        </p>
                        <p className="mt-2 text-muted-foreground">
                            {t('Prices include all fees. If the organizer cancels, you get a full refund including fees, back to how you paid.')}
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

                        <ul className="mt-4 divide-y">
                            {event.ticketTypes.map((type) => {
                                const soldOut = type.remaining === 0;

                                return (
                                    <li key={type.id} className={cn('flex items-center gap-3 py-4', soldOut && 'opacity-60')}>
                                        <div className="min-w-0 flex-1">
                                            <p className="font-semibold">{type.name}</p>
                                            <p className="text-sm text-muted-foreground">{type.description}</p>
                                            <p className="mt-1 font-semibold tabular-nums">{type.buyerPrice === 0 ? t('Free') : formatMoney(type.buyerPrice, { locale })}</p>
                                            {!soldOut && type.remaining < 50 && <p className="text-xs font-medium text-destructive">{t('Only :count left', { count: type.remaining })}</p>}
                                        </div>
                                        {soldOut ? (
                                            <Badge variant="secondary">{t('Sold out')}</Badge>
                                        ) : (
                                            <QuantityStepper
                                                label={type.name}
                                                value={quantities[type.id] ?? 0}
                                                max={Math.min(type.maxPerOrder, type.remaining)}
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
                            <Button size="lg" className="mt-4 w-full" disabled={count === 0} onClick={checkout}>
                                {event.seated ? t('Choose seats') : t('Get tickets')}
                            </Button>
                        </div>
                    </Card>
                </aside>
            </div>

            <div className="fixed inset-x-0 bottom-16 z-30 border-t bg-background/95 p-3 backdrop-blur-md md:bottom-0 lg:hidden">
                <div className="mx-auto flex max-w-7xl items-center gap-4 px-1">
                    <div className="min-w-0 flex-1">
                        <p className="text-xs text-muted-foreground">{count > 0 ? t(':count tickets', { count }) : t('All-in price')}</p>
                        <p className="text-lg font-bold tabular-nums">{count > 0 ? formatMoney(total, { locale }) : '—'}</p>
                    </div>
                    {count > 0 ? (
                        <Button size="lg" onClick={checkout}>
                            {event.seated ? t('Choose seats') : t('Get tickets')}
                        </Button>
                    ) : (
                        <a href="#tickets" className={cn(buttonVariants({ size: 'lg' }))}>
                            {t('Select tickets')}
                        </a>
                    )}
                </div>
            </div>
        </>
    );
}

EventShow.layout = (page: ReactNode) => <PublicLayout>{page}</PublicLayout>;
