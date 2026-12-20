import { Head, Link, router } from '@inertiajs/react';
import { Accessibility, ArrowLeft, Minus, Plus, RotateCcw } from 'lucide-react';
import { useMemo, useState, type ReactNode } from 'react';
import { TransformComponent, TransformWrapper } from 'react-zoom-pan-pinch';
import { Button } from '@/components/ui/button';
import { Tabs, TabsContent, TabsList, TabsTrigger } from '@/components/ui/overlay';
import { useLiveReload } from '@/hooks/use-realtime';
import { useTrans } from '@/hooks/use-trans';
import PublicLayout from '@/layouts/public-layout';
import { formatMoney } from '@/lib/money';
import { cn } from '@/lib/utils';

const SEAT_RADIUS = 9;

type Zone = { key: string; name: string; ticket_name: string; color: string; buyer_price: number; on_sale: boolean };
type Seat = { id: number; row: string; number: string; label: string; x: number; y: number; zone: string; accessible: boolean };

type SeatsProps = {
    event: { ulid: string; slug: string; title: string; starts_at: string | null; is_on_sale: boolean };
    map: { width: number; height: number; stage: { label?: string; x: number; y: number; w: number; h: number } | null };
    zones: Zone[];
    seats: Seat[];
    taken: number[];
    maxSeats: number;
};

/**
 * Let buyers select seats while availability changes. Remove a selected seat if another
 * buyer reserves it first.
 */
export default function EventSeats({ event, map, zones, seats, taken, maxSeats }: SeatsProps) {
    const { t, locale } = useTrans();
    const [selected, setSelected] = useState<number[]>([]);
    const [submitting, setSubmitting] = useState(false);

    // Someone else may grab seats while this buyer chooses.
    useLiveReload({ only: ['taken'], channel: `event.${event.ulid}.seats`, event: 'seats.changed', interval: 5000 });

    const zoneByKey = useMemo(() => Object.fromEntries(zones.map((zone) => [zone.key, zone])), [zones]);
    const takenSet = useMemo(() => new Set(taken), [taken]);
    const isAvailable = (seat: Seat) => !takenSet.has(seat.id) && zoneByKey[seat.zone]?.on_sale;

    // Drop selections that were just taken by someone else.
    const activeSelection = selected.filter((id) => !takenSet.has(id));

    /**
     * Check availability again at click time. Buyers at the selection limit can still
     * remove a seat to make room for another.
     */
    const toggle = (seat: Seat) => {
        if (!isAvailable(seat)) {
            return;
        }

        setSelected((current) => (current.includes(seat.id) ? current.filter((id) => id !== seat.id) : current.length < maxSeats ? [...current, seat.id] : current));
    };

    const chosen = seats.filter((seat) => activeSelection.includes(seat.id));
    const total = chosen.reduce((sum, seat) => sum + (zoneByKey[seat.zone]?.buyer_price ?? 0), 0);

    const hold = () => {
        router.post(route('checkout.store', event.slug), { seats: activeSelection }, { onStart: () => setSubmitting(true), onFinish: () => setSubmitting(false) });
    };

    const seatTitle = (seat: Seat) =>
        `${t('Row')} ${seat.row}, ${t('Seat')} ${seat.number} · ${zoneByKey[seat.zone]?.name ?? ''}${seat.accessible ? ` · ${t('Accessible')}` : ''}${!isAvailable(seat) ? ` · ${t('Taken')}` : ''}`;

    return (
        <>
            <Head title={t('Choose seats')} />

            <div className="mx-auto max-w-7xl px-4 py-6 pb-36 lg:pb-10">
                <Link href={route('events.show', event.slug)} className="inline-flex items-center gap-1 text-sm text-muted-foreground hover:text-foreground">
                    <ArrowLeft className="size-4" aria-hidden /> {event.title}
                </Link>
                <h1 className="mt-2 text-2xl font-bold tracking-tight">{t('Choose your seats')}</h1>
                <p className="mt-1 text-sm text-muted-foreground">{t('Up to :count seats per order. Prices include all fees.', { count: maxSeats })}</p>

                <ul className="mt-4 flex flex-wrap gap-4 text-sm">
                    {zones.map((zone) => (
                        <li key={zone.key} className={cn('flex items-center gap-2', !zone.on_sale && 'opacity-50')}>
                            <span className="size-3.5 rounded-full" style={{ background: zone.color }} aria-hidden />
                            {zone.name} · <span className="font-semibold tabular-nums">{formatMoney(zone.buyer_price, { locale })}</span>
                        </li>
                    ))}
                    <li className="flex items-center gap-2">
                        <span className="size-3.5 rounded-full bg-muted-foreground/30" aria-hidden /> {t('Taken')}
                    </li>
                    <li className="flex items-center gap-2">
                        <Accessibility className="size-4" aria-hidden /> {t('Accessible')}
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
                                <TransformWrapper minScale={0.8} maxScale={6} initialScale={1} centerOnInit>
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
                                                <svg viewBox={`0 0 ${map.width} ${map.height}`} className="h-auto w-full touch-none select-none" role="group" aria-label={t('Seat map')}>
                                                    {map.stage && (
                                                        <>
                                                            <rect x={map.stage.x} y={map.stage.y} width={map.stage.w} height={map.stage.h} rx={10} className="fill-foreground" />
                                                            <text
                                                                x={map.stage.x + map.stage.w / 2}
                                                                y={map.stage.y + map.stage.h / 2 + 5}
                                                                textAnchor="middle"
                                                                className="fill-background text-[14px] font-bold tracking-widest uppercase"
                                                            >
                                                                {map.stage.label || t('STAGE')}
                                                            </text>
                                                        </>
                                                    )}
                                                    {seats.map((seat) => {
                                                        const available = isAvailable(seat);
                                                        const isSelected = activeSelection.includes(seat.id);

                                                        return (
                                                            <g key={seat.id} onClick={() => toggle(seat)} className={cn(available && 'cursor-pointer')}>
                                                                <title>{seatTitle(seat)}</title>
                                                                <circle
                                                                    cx={seat.x}
                                                                    cy={seat.y}
                                                                    r={SEAT_RADIUS}
                                                                    fill={available ? zoneByKey[seat.zone]?.color : 'var(--muted-foreground)'}
                                                                    fillOpacity={!available ? 0.25 : isSelected ? 1 : 0.55}
                                                                    stroke={isSelected ? 'var(--foreground)' : 'none'}
                                                                    strokeWidth={2.5}
                                                                />
                                                                {seat.accessible && available && (
                                                                    <text x={seat.x} y={seat.y + 3.5} textAnchor="middle" className="pointer-events-none fill-white text-[9px] font-bold">
                                                                        ♿
                                                                    </text>
                                                                )}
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
                                    {seats.filter(isAvailable).map((seat) => (
                                        <li key={seat.id}>
                                            <label className="flex cursor-pointer items-center gap-3 px-4 py-3 hover:bg-muted/50">
                                                <input
                                                    type="checkbox"
                                                    className="size-4 accent-[var(--primary)]"
                                                    checked={activeSelection.includes(seat.id)}
                                                    onChange={() => toggle(seat)}
                                                    disabled={!activeSelection.includes(seat.id) && activeSelection.length >= maxSeats}
                                                />
                                                <span className="flex-1">
                                                    {t('Row')} {seat.row}, {t('Seat')} {seat.number} <span className="text-muted-foreground">· {zoneByKey[seat.zone]?.name}</span>
                                                    {seat.accessible && <Accessibility className="ml-1.5 inline size-4 text-muted-foreground" aria-label={t('Accessible')} />}
                                                </span>
                                                <span className="font-semibold tabular-nums">{formatMoney(zoneByKey[seat.zone]?.buyer_price ?? 0, { locale })}</span>
                                            </label>
                                        </li>
                                    ))}
                                </ul>
                            </div>
                        </TabsContent>
                    </Tabs>

                    <aside className="fixed inset-x-0 bottom-16 z-30 border-t bg-background/95 p-4 backdrop-blur-md md:bottom-0 lg:static lg:self-start lg:rounded-2xl lg:border lg:bg-card">
                        <p className="text-sm text-muted-foreground">{t(':selected of :wanted seats selected', { selected: activeSelection.length, wanted: maxSeats })}</p>
                        <p className="mt-1 hidden min-h-6 text-sm font-medium lg:block">{chosen.map((seat) => seat.label).join(', ')}</p>
                        <div className="mt-2 flex items-center justify-between gap-4 lg:block">
                            <p className="text-xl font-bold tabular-nums">{formatMoney(total, { locale })}</p>
                            <Button size="lg" className="lg:mt-4 lg:w-full" disabled={activeSelection.length === 0 || submitting || !event.is_on_sale} onClick={hold}>
                                {submitting ? t('Holding your seats…') : t('Continue')}
                            </Button>
                        </div>
                    </aside>
                </div>
            </div>
        </>
    );
}

EventSeats.layout = (page: ReactNode) => <PublicLayout>{page}</PublicLayout>;
