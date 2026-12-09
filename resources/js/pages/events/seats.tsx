import { Head, Link, router } from '@inertiajs/react';
import { ArrowLeft, Minus, Plus, RotateCcw } from 'lucide-react';
import { useMemo, useState, type ReactNode } from 'react';
import { TransformComponent, TransformWrapper } from 'react-zoom-pan-pinch';
import { Button } from '@/components/ui/button';
import { Tabs, TabsContent, TabsList, TabsTrigger } from '@/components/ui/overlay';
import { findEvent, type TicketType } from '@/data/mock';
import { buildSeats, SEAT_GAP, SEATS_PER_ROW, type Seat } from '@/data/seats';
import { useTrans } from '@/hooks/use-trans';
import PublicLayout from '@/layouts/public-layout';
import { formatMoney } from '@/lib/money';
import { cn } from '@/lib/utils';

const ZONE_COLORS = ['oklch(0.65 0.2 13)', 'oklch(0.7 0.15 75)', 'oklch(0.62 0.15 250)', 'oklch(0.65 0.14 160)'];

export default function EventSeats({ slug, tickets }: { slug: string; tickets: Record<string, string> }) {
    const { t, locale } = useTrans();
    const event = findEvent(slug);
    const seats = useMemo(() => buildSeats(event.ticketTypes), [event]);
    const zoneColor = (zone: TicketType) => ZONE_COLORS[[...event.ticketTypes].sort((a, b) => b.price - a.price).indexOf(zone) % ZONE_COLORS.length];

    const wanted = Object.values(tickets ?? {}).reduce((sum, value) => sum + Number(value), 0) || 4;
    const [selected, setSelected] = useState<string[]>([]);

    const toggle = (seat: Seat) => {
        if (seat.taken) {
            return;
        }

        setSelected((current) => (current.includes(seat.id) ? current.filter((id) => id !== seat.id) : current.length < wanted ? [...current, seat.id] : current));
    };

    const chosen = seats.filter((seat) => selected.includes(seat.id));
    const total = chosen.reduce((sum, seat) => sum + seat.zone.buyerPrice, 0);
    const width = 30 * 2 + SEATS_PER_ROW * SEAT_GAP + 24;
    const height = (seats.at(-1)?.y ?? 0) + 50;

    return (
        <>
            <Head title={t('Choose seats')} />

            <div className="mx-auto max-w-7xl px-4 py-6 pb-36 lg:pb-10">
                <Link href={route('events.show', event.slug)} className="inline-flex items-center gap-1 text-sm text-muted-foreground hover:text-foreground">
                    <ArrowLeft className="size-4" aria-hidden /> {event.title}
                </Link>
                <h1 className="mt-2 text-2xl font-bold tracking-tight">{t('Choose :count seats', { count: wanted })}</h1>

                <ul className="mt-4 flex flex-wrap gap-4 text-sm">
                    {event.ticketTypes.map((zone) => (
                        <li key={zone.id} className="flex items-center gap-2">
                            <span className="size-3.5 rounded" style={{ background: zoneColor(zone) }} aria-hidden />
                            {zone.name} · <span className="font-semibold tabular-nums">{formatMoney(zone.buyerPrice, { locale })}</span>
                        </li>
                    ))}
                    <li className="flex items-center gap-2">
                        <span className="size-3.5 rounded bg-muted-foreground/30" aria-hidden /> {t('Taken')}
                    </li>
                </ul>

                <div className="mt-6 grid gap-6 lg:grid-cols-[1fr_20rem]">
                    <Tabs defaultValue="map">
                        <TabsList>
                            <TabsTrigger value="map">{t('Seat map')}</TabsTrigger>
                            <TabsTrigger value="list">{t('List view')}</TabsTrigger>
                        </TabsList>

                        <TabsContent value="map" className="mt-4">
                            <div className="relative overflow-hidden rounded-2xl border bg-card">
                                <TransformWrapper minScale={0.8} maxScale={4} initialScale={1} centerOnInit>
                                    {({ zoomIn, zoomOut, resetTransform }) => (
                                        <>
                                            <div className="absolute top-3 right-3 z-10 flex flex-col gap-1">
                                                <Button size="icon" variant="outline" className="size-9 bg-background" onClick={() => zoomIn()} aria-label={t('Zoom in')}>
                                                    <Plus />
                                                </Button>
                                                <Button size="icon" variant="outline" className="size-9 bg-background" onClick={() => zoomOut()} aria-label={t('Zoom out')}>
                                                    <Minus />
                                                </Button>
                                                <Button size="icon" variant="outline" className="size-9 bg-background" onClick={() => resetTransform()} aria-label={t('Reset zoom')}>
                                                    <RotateCcw />
                                                </Button>
                                            </div>
                                            <TransformComponent wrapperClass="!w-full" contentClass="!w-full">
                                                <svg viewBox={`0 0 ${width} ${height}`} className="h-auto w-full touch-none select-none" role="group" aria-label={t('Seat map')}>
                                                    <rect x={width * 0.2} y={20} width={width * 0.6} height={44} rx={10} className="fill-foreground" />
                                                    <text x={width / 2} y={48} textAnchor="middle" className="fill-background text-[14px] font-bold tracking-widest">
                                                        {t('STAGE')}
                                                    </text>
                                                    {seats.map((seat) => {
                                                        const isSelected = selected.includes(seat.id);

                                                        return (
                                                            <g key={seat.id} onClick={() => toggle(seat)} className={cn(!seat.taken && 'cursor-pointer')}>
                                                                <title>{`${t('Row')} ${seat.row}, ${t('Seat')} ${seat.number} · ${seat.zone.name}${seat.taken ? ` · ${t('Taken')}` : ''}`}</title>
                                                                <rect
                                                                    x={seat.x}
                                                                    y={seat.y}
                                                                    width={20}
                                                                    height={20}
                                                                    rx={5}
                                                                    fill={seat.taken ? 'var(--muted-foreground)' : zoneColor(seat.zone)}
                                                                    fillOpacity={seat.taken ? 0.25 : isSelected ? 1 : 0.55}
                                                                    stroke={isSelected ? 'var(--foreground)' : 'none'}
                                                                    strokeWidth={2.5}
                                                                />
                                                            </g>
                                                        );
                                                    })}
                                                </svg>
                                            </TransformComponent>
                                        </>
                                    )}
                                </TransformWrapper>
                            </div>
                            <p className="mt-2 text-xs text-muted-foreground">{t('Pinch or use the buttons to zoom. Tap a seat to select it.')}</p>
                        </TabsContent>

                        <TabsContent value="list" className="mt-4">
                            <div className="max-h-[28rem] overflow-y-auto rounded-2xl border">
                                <ul className="divide-y">
                                    {seats
                                        .filter((seat) => !seat.taken)
                                        .map((seat) => (
                                            <li key={seat.id}>
                                                <label className="flex cursor-pointer items-center gap-3 px-4 py-3 hover:bg-muted/50">
                                                    <input
                                                        type="checkbox"
                                                        className="size-4 accent-[var(--primary)]"
                                                        checked={selected.includes(seat.id)}
                                                        onChange={() => toggle(seat)}
                                                        disabled={!selected.includes(seat.id) && selected.length >= wanted}
                                                    />
                                                    <span className="flex-1">
                                                        {t('Row')} {seat.row}, {t('Seat')} {seat.number} <span className="text-muted-foreground">· {seat.zone.name}</span>
                                                    </span>
                                                    <span className="font-semibold tabular-nums">{formatMoney(seat.zone.buyerPrice, { locale })}</span>
                                                </label>
                                            </li>
                                        ))}
                                </ul>
                            </div>
                        </TabsContent>
                    </Tabs>

                    <aside className="fixed inset-x-0 bottom-16 z-30 border-t bg-background/95 p-4 backdrop-blur-md md:bottom-0 lg:static lg:self-start lg:rounded-2xl lg:border lg:bg-card">
                        <p className="text-sm text-muted-foreground">{t(':selected of :wanted seats selected', { selected: selected.length, wanted })}</p>
                        <p className="mt-1 hidden min-h-6 text-sm font-medium lg:block">{chosen.map((seat) => seat.id).join(', ')}</p>
                        <div className="mt-2 flex items-center justify-between gap-4 lg:block">
                            <p className="text-xl font-bold tabular-nums">{formatMoney(total, { locale })}</p>
                            <Button
                                size="lg"
                                className="lg:mt-4 lg:w-full"
                                disabled={selected.length === 0}
                                onClick={() => router.get(route('checkout.show', event.slug), { seats: selected.join(',') })}
                            >
                                {t('Continue')}
                            </Button>
                        </div>
                    </aside>
                </div>
            </div>
        </>
    );
}

EventSeats.layout = (page: ReactNode) => <PublicLayout>{page}</PublicLayout>;
