import { Head, Link, router, usePage } from '@inertiajs/react';
import { Accessibility, ArrowLeft, Ban, Eraser, MousePointer2, Plus, Save, Trash2 } from 'lucide-react';
import { useMemo, useRef, useState, type PointerEvent as ReactPointerEvent, type ReactNode } from 'react';
import { Button, buttonVariants } from '@/components/ui/button';
import { Field, Input, NativeSelect } from '@/components/ui/input';
import { Card } from '@/components/ui/primitives';
import { useTrans } from '@/hooks/use-trans';
import OrganizerLayout from '@/layouts/organizer-layout';
import { EMPTY_LAYOUT, nextRowAfter, sectionBounds, sectionSeats, ZONE_COLORS, type LayoutSection, type SeatMapLayoutData, type SeatState } from '@/lib/seat-maps';
import { cn } from '@/lib/utils';

type Tool = 'select' | SeatState;

interface DesignerProps {
    venue: { id: number; name: string };
    seatMap: { id: number; name: string; version: number; layout: SeatMapLayoutData } | null;
    returnTo: string | null;
    locked: boolean;
}

type Drag = { kind: 'section'; id: string; dx: number; dy: number } | { kind: 'stage'; dx: number; dy: number };

const SEAT_RADIUS = 9;
const GRID = 5;

function snap(value: number): number {
    return Math.round(value / GRID) * GRID;
}

function NumberField({ id, label, value, onChange, min, max }: { id: string; label: string; value: number; onChange: (value: number) => void; min: number; max: number }) {
    return (
        <Field label={label} htmlFor={id}>
            <Input id={id} type="number" min={min} max={max} value={value} onChange={(e) => onChange(Math.min(max, Math.max(min, Number(e.target.value) || min)))} />
        </Field>
    );
}

/**
 * Design a venue's seating layout. Saving a locked map creates a new version so existing
 * tickets keep their seat references.
 */
export default function SeatMapDesigner({ venue, seatMap, returnTo, locked }: DesignerProps) {
    const { t } = useTrans();
    const { errors } = usePage<{ errors: Record<string, string> }>().props;
    const [name, setName] = useState(seatMap?.name ?? t('Main hall'));
    const [layout, setLayout] = useState<SeatMapLayoutData>(() => {
        const base = seatMap?.layout ?? EMPTY_LAYOUT;

        return { ...EMPTY_LAYOUT, ...base, zones: base.zones?.length ? base.zones : EMPTY_LAYOUT.zones, sections: base.sections ?? [] };
    });
    const [selectedId, setSelectedId] = useState<string | null>(layout.sections[0]?.id ?? null);
    const [tool, setTool] = useState<Tool>('select');
    const [saving, setSaving] = useState(false);
    const svg = useRef<SVGSVGElement>(null);
    const drag = useRef<Drag | null>(null);

    const selected = layout.sections.find((section) => section.id === selectedId) ?? null;
    const zoneColor = (key: string) => layout.zones.find((zone) => zone.key === key)?.color ?? '#888';

    /**
     * Accessible seats count toward sellable capacity. Blocked seats remain on the map,
     * while removed positions are gaps and count toward neither total.
     */
    const counts = useMemo(() => {
        let sellable = 0;
        let accessible = 0;
        let blocked = 0;

        for (const section of layout.sections) {
            for (const seat of sectionSeats(section)) {
                if (seat.state === 'removed') continue;
                if (seat.state === 'blocked') blocked++;
                else sellable++;
                if (seat.state === 'accessible') accessible++;
            }
        }

        return { sellable, accessible, blocked };
    }, [layout.sections]);

    const updateSection = (id: string, patch: Partial<LayoutSection>) => setLayout((current) => ({ ...current, sections: current.sections.map((section) => (section.id === id ? { ...section, ...patch } : section)) }));

    /**
     * Place the new block below the stage and existing sections. Continue row labels from
     * the last section to avoid duplicate seat numbers.
     */
    const addSection = () => {
        const id = `s${Date.now().toString(36)}`;
        const lowest = layout.sections.reduce((max, section) => Math.max(max, section.y + section.rows * section.row_spacing), (layout.stage?.y ?? 0) + (layout.stage?.h ?? 0) + 40);
        const section: LayoutSection = {
            id,
            name: t('Section :number', { number: layout.sections.length + 1 }),
            zone: layout.zones[0].key,
            x: snap(layout.width / 2 - 5 * 30),
            y: snap(lowest + 20),
            rows: 4,
            seats_per_row: 10,
            first_row: nextRowAfter(layout.sections),
            first_number: 1,
            seat_spacing: 30,
            row_spacing: 32,
        };

        setLayout((current) => ({ ...current, height: Math.max(current.height, section.y + 4 * 32 + 40), sections: [...current.sections, section] }));
        setSelectedId(id);
        setTool('select');
    };

    const addZone = () => {
        const index = layout.zones.length;
        setLayout((current) => ({ ...current, zones: [...current.zones, { key: `zone-${index + 1}`, name: t('Zone :number', { number: index + 1 }), color: ZONE_COLORS[index % ZONE_COLORS.length] }] }));
    };

    /**
     * Convert screen coordinates into the seat map's coordinate system so dragging still
     * follows the pointer when the SVG is scaled.
     */
    const toPoint = (event: ReactPointerEvent) => {
        const matrix = svg.current!.getScreenCTM()!.inverse();
        const point = new DOMPoint(event.clientX, event.clientY).matrixTransform(matrix);

        return { x: point.x, y: point.y };
    };

    /**
     * Remember where the pointer grabbed the stage or section. Subtracting this offset
     * during movement keeps the object from jumping to the pointer.
     */
    const startDrag = (event: ReactPointerEvent, target: Drag['kind'], section?: LayoutSection) => {
        if (tool !== 'select') return;
        event.stopPropagation();
        (event.target as Element).setPointerCapture?.(event.pointerId);
        const point = toPoint(event);

        if (target === 'section' && section) {
            setSelectedId(section.id);
            drag.current = { kind: 'section', id: section.id, dx: point.x - section.x, dy: point.y - section.y };
        } else if (layout.stage) {
            drag.current = { kind: 'stage', dx: point.x - layout.stage.x, dy: point.y - layout.stage.y };
        }
    };

    const moveDrag = (event: ReactPointerEvent) => {
        const current = drag.current;
        if (!current) return;
        const point = toPoint(event);
        const x = snap(point.x - current.dx);
        const y = snap(point.y - current.dy);

        if (current.kind === 'section') {
            updateSection(current.id, { x, y });
        } else {
            setLayout((value) => (value.stage ? { ...value, stage: { ...value.stage, x, y } } : value));
        }
    };

    /**
     * Store only exceptions to the section's regular layout. Applying the same tool again
     * removes the exception and restores the default seat.
     */
    const toggleSeat = (section: LayoutSection, label: string) => {
        if (tool === 'select') return;
        const seats = { ...(section.seats ?? {}) };

        if (seats[label] === tool) delete seats[label];
        else seats[label] = tool;

        updateSection(section.id, { seats });
    };

    const nudge = (event: React.KeyboardEvent) => {
        if (!selected) return;
        const step = event.shiftKey ? 50 : 10;
        const delta: Record<string, [number, number]> = { ArrowLeft: [-step, 0], ArrowRight: [step, 0], ArrowUp: [0, -step], ArrowDown: [0, step] };
        const move = delta[event.key];

        if (move) {
            event.preventDefault();
            updateSection(selected.id, { x: selected.x + move[0], y: selected.y + move[1] });
        }
    };

    const save = () => {
        setSaving(true);
        const payload = { name, layout, return_to: returnTo };
        const options = { preserveScroll: true, onFinish: () => setSaving(false) };

        if (seatMap) {
            router.put(route('organizer.seat-maps.update', [venue.id, seatMap.id]), payload, options);
        } else {
            router.post(route('organizer.seat-maps.store', venue.id), payload, options);
        }
    };

    const tools: { key: Tool; label: string; icon: ReactNode }[] = [
        { key: 'select', label: t('Move sections'), icon: <MousePointer2 /> },
        { key: 'accessible', label: t('Mark accessible'), icon: <Accessibility /> },
        { key: 'blocked', label: t('Hold / kill (not sold)'), icon: <Ban /> },
        { key: 'removed', label: t('Remove seat (gap)'), icon: <Eraser /> },
    ];
    const errorList = Object.entries(errors);

    return (
        <>
            <Head title={t('Seat map designer')} />
            <div className="grid gap-4">
                <div className="flex flex-wrap items-center gap-3">
                    {returnTo && (
                        <Link href={route('organizer.events.edit', [returnTo, 'tickets'])} className={buttonVariants({ variant: 'ghost', size: 'sm' })}>
                            <ArrowLeft /> {t('Back to tickets')}
                        </Link>
                    )}
                    <div>
                        <h2 className="text-xl font-bold">{t('Seat map for :venue', { venue: venue.name })}</h2>
                        <p className="text-sm text-muted-foreground">
                            {t(':sellable seats for sale · :accessible accessible · :blocked held', counts)}
                            {seatMap && seatMap.version > 1 && ` · ${t('Version :version', { version: seatMap.version })}`}
                        </p>
                    </div>
                    <Button type="button" className="ml-auto" onClick={save} disabled={saving || layout.sections.length === 0}>
                        <Save /> {saving ? t('Saving…') : t('Save seat map')}
                    </Button>
                </div>

                {locked && <p className="rounded-lg bg-warning/15 p-3 text-sm">{t('An event that is live uses this map. Saving creates a new version; live events keep the current one.')}</p>}
                {errorList.length > 0 && (
                    <ul className="rounded-lg bg-destructive/10 p-3 text-sm text-destructive">
                        {errorList.map(([key, message]) => (
                            <li key={key}>{message}</li>
                        ))}
                    </ul>
                )}

                <div className="grid gap-4 lg:grid-cols-[1fr_20rem]">
                    <Card className="min-w-0 overflow-hidden">
                        <div className="flex flex-wrap gap-1 border-b p-2" role="toolbar" aria-label={t('Tools')}>
                            {tools.map((item) => (
                                <button
                                    key={item.key}
                                    type="button"
                                    onClick={() => setTool(item.key)}
                                    aria-pressed={tool === item.key}
                                    className={cn('inline-flex items-center gap-1.5 rounded-md px-2.5 py-1.5 text-sm [&_svg]:size-4', tool === item.key ? 'bg-accent text-accent-foreground' : 'text-muted-foreground hover:bg-muted')}
                                >
                                    {item.icon} {item.label}
                                </button>
                            ))}
                        </div>
                        <div className="overflow-auto bg-muted/30" tabIndex={0} onKeyDown={nudge} aria-label={t('Seat map canvas. Use arrow keys to move the selected section.')}>
                            <svg
                                ref={svg}
                                viewBox={`0 0 ${layout.width} ${layout.height}`}
                                className="block w-full touch-none select-none"
                                style={{ minWidth: 640 }}
                                onPointerMove={moveDrag}
                                onPointerUp={() => (drag.current = null)}
                                onPointerLeave={() => (drag.current = null)}
                                onPointerDown={() => tool === 'select' && setSelectedId(null)}
                                role="img"
                                aria-label={t('Seat map preview')}
                            >
                                <defs>
                                    <pattern id="grid" width="50" height="50" patternUnits="userSpaceOnUse">
                                        <path d="M 50 0 L 0 0 0 50" fill="none" stroke="currentColor" strokeOpacity="0.06" />
                                    </pattern>
                                </defs>
                                <rect width={layout.width} height={layout.height} fill="url(#grid)" />
                                {layout.stage && (
                                    <g onPointerDown={(e) => startDrag(e, 'stage')} className={tool === 'select' ? 'cursor-move' : undefined}>
                                        <rect x={layout.stage.x} y={layout.stage.y} width={layout.stage.w} height={layout.stage.h} rx={8} className="fill-foreground/80" />
                                        <text x={layout.stage.x + layout.stage.w / 2} y={layout.stage.y + layout.stage.h / 2 + 5} textAnchor="middle" className="fill-background text-sm font-semibold">
                                            {layout.stage.label || t('Stage')}
                                        </text>
                                    </g>
                                )}
                                {layout.sections.map((section) => {
                                    const bounds = sectionBounds(section);
                                    const isSelected = section.id === selectedId;
                                    const color = zoneColor(section.zone);

                                    return (
                                        <g key={section.id}>
                                            <rect
                                                x={bounds.x}
                                                y={bounds.y}
                                                width={bounds.w}
                                                height={bounds.h}
                                                rx={6}
                                                fill={color}
                                                fillOpacity={isSelected ? 0.12 : 0.04}
                                                stroke={isSelected ? color : 'transparent'}
                                                strokeDasharray="6 4"
                                                className={tool === 'select' ? 'cursor-move' : undefined}
                                                onPointerDown={(e) => startDrag(e, 'section', section)}
                                            />
                                            <text x={bounds.x} y={bounds.y - 6} className="fill-muted-foreground text-xs">
                                                {section.name}
                                            </text>
                                            {sectionSeats(section).map((seat) => (
                                                <g
                                                    key={seat.label}
                                                    onPointerDown={(e) => {
                                                        if (tool !== 'select') {
                                                            e.stopPropagation();
                                                            toggleSeat(section, seat.label);
                                                        } else {
                                                            startDrag(e, 'section', section);
                                                        }
                                                    }}
                                                    className={tool !== 'select' ? 'cursor-pointer' : undefined}
                                                >
                                                    <title>{`${section.name} ${seat.label}${seat.state ? ` (${seat.state})` : ''}`}</title>
                                                    <circle
                                                        cx={seat.x}
                                                        cy={seat.y}
                                                        r={SEAT_RADIUS}
                                                        fill={seat.state === 'removed' ? 'transparent' : seat.state === 'blocked' ? '#9ca3af' : color}
                                                        stroke={seat.state === 'removed' ? '#9ca3af' : 'none'}
                                                        strokeDasharray={seat.state === 'removed' ? '2 2' : undefined}
                                                        fillOpacity={seat.state === 'blocked' ? 0.6 : 1}
                                                    />
                                                    {seat.state === 'accessible' && (
                                                        <text x={seat.x} y={seat.y + 4} textAnchor="middle" className="pointer-events-none fill-white text-[10px] font-bold">
                                                            ♿
                                                        </text>
                                                    )}
                                                    {seat.state === 'blocked' && <path d={`M${seat.x - 4} ${seat.y - 4} L${seat.x + 4} ${seat.y + 4} M${seat.x + 4} ${seat.y - 4} L${seat.x - 4} ${seat.y + 4}`} stroke="white" strokeWidth={2} className="pointer-events-none" />}
                                                </g>
                                            ))}
                                        </g>
                                    );
                                })}
                            </svg>
                        </div>
                    </Card>

                    <div className="grid content-start gap-4">
                        <Card className="grid gap-4 p-4">
                            <Field label={t('Map name')} htmlFor="map-name" error={errors.name}>
                                <Input id="map-name" value={name} onChange={(e) => setName(e.target.value)} maxLength={60} />
                            </Field>
                            <div className="grid grid-cols-2 gap-3">
                                <NumberField id="canvas-width" label={t('Canvas width')} value={layout.width} min={200} max={5000} onChange={(width) => setLayout((current) => ({ ...current, width }))} />
                                <NumberField id="canvas-height" label={t('Canvas height')} value={layout.height} min={200} max={5000} onChange={(height) => setLayout((current) => ({ ...current, height }))} />
                            </div>
                        </Card>

                        <Card className="grid gap-3 p-4">
                            <div className="flex items-center justify-between">
                                <h3 className="font-semibold">{t('Price zones')}</h3>
                                <Button type="button" variant="ghost" size="sm" onClick={addZone} disabled={layout.zones.length >= 12}>
                                    <Plus /> {t('Add')}
                                </Button>
                            </div>
                            {layout.zones.map((zone, index) => (
                                <div key={index} className="flex items-center gap-2">
                                    <input type="color" value={zone.color} onChange={(e) => setLayout((current) => ({ ...current, zones: current.zones.map((item, i) => (i === index ? { ...item, color: e.target.value } : item)) }))} className="size-9 shrink-0 cursor-pointer rounded border" aria-label={t('Colour for :zone', { zone: zone.name })} />
                                    <Input
                                        value={zone.name}
                                        onChange={(e) => setLayout((current) => ({ ...current, zones: current.zones.map((item, i) => (i === index ? { ...item, name: e.target.value } : item)) }))}
                                        aria-label={t('Zone name')}
                                    />
                                    <Button
                                        type="button"
                                        variant="ghost"
                                        size="icon"
                                        disabled={layout.zones.length <= 1 || layout.sections.some((section) => section.zone === zone.key)}
                                        onClick={() => setLayout((current) => ({ ...current, zones: current.zones.filter((_, i) => i !== index) }))}
                                        aria-label={t('Remove zone')}
                                    >
                                        <Trash2 />
                                    </Button>
                                </div>
                            ))}
                            <p className="text-xs text-muted-foreground">{t('Each zone becomes a seated ticket type with its own price.')}</p>
                        </Card>

                        <Card className="grid gap-3 p-4">
                            <div className="flex items-center justify-between">
                                <h3 className="font-semibold">{t('Sections')}</h3>
                                <Button type="button" variant="ghost" size="sm" onClick={addSection}>
                                    <Plus /> {t('Add section')}
                                </Button>
                            </div>
                            {layout.sections.length === 0 && <p className="text-sm text-muted-foreground">{t('Add a section: a block of rows and seats.')}</p>}
                            <div className="flex flex-wrap gap-1">
                                {layout.sections.map((section) => (
                                    <button key={section.id} type="button" onClick={() => setSelectedId(section.id)} aria-pressed={section.id === selectedId} className={cn('rounded-md border px-2.5 py-1 text-sm', section.id === selectedId && 'border-primary bg-primary/5')}>
                                        {section.name}
                                    </button>
                                ))}
                            </div>
                            {selected && (
                                <div className="grid gap-3 border-t pt-3">
                                    <Field label={t('Section name')} htmlFor="section-name">
                                        <Input id="section-name" value={selected.name} onChange={(e) => updateSection(selected.id, { name: e.target.value })} maxLength={40} />
                                    </Field>
                                    <Field label={t('Price zone')} htmlFor="section-zone">
                                        <NativeSelect id="section-zone" value={selected.zone} onChange={(e) => updateSection(selected.id, { zone: e.target.value })}>
                                            {layout.zones.map((zone) => (
                                                <option key={zone.key} value={zone.key}>
                                                    {zone.name}
                                                </option>
                                            ))}
                                        </NativeSelect>
                                    </Field>
                                    <div className="grid grid-cols-2 gap-3">
                                        <NumberField id="section-rows" label={t('Rows')} value={selected.rows} min={1} max={100} onChange={(rows) => updateSection(selected.id, { rows })} />
                                        <NumberField id="section-seats" label={t('Seats per row')} value={selected.seats_per_row} min={1} max={200} onChange={(seats_per_row) => updateSection(selected.id, { seats_per_row })} />
                                        <Field label={t('First row')} htmlFor="section-first-row">
                                            <Input id="section-first-row" value={selected.first_row} maxLength={2} onChange={(e) => updateSection(selected.id, { first_row: e.target.value.toUpperCase().replace(/[^A-Z]/g, '') || 'A' })} />
                                        </Field>
                                        <NumberField id="section-first-number" label={t('First seat number')} value={selected.first_number} min={0} max={999} onChange={(first_number) => updateSection(selected.id, { first_number })} />
                                        <NumberField id="section-seat-spacing" label={t('Seat spacing')} value={selected.seat_spacing} min={20} max={100} onChange={(seat_spacing) => updateSection(selected.id, { seat_spacing })} />
                                        <NumberField id="section-row-spacing" label={t('Row spacing')} value={selected.row_spacing} min={20} max={100} onChange={(row_spacing) => updateSection(selected.id, { row_spacing })} />
                                    </div>
                                    <Button
                                        type="button"
                                        variant="outline"
                                        onClick={() => {
                                            setLayout((current) => ({ ...current, sections: current.sections.filter((section) => section.id !== selected.id) }));
                                            setSelectedId(null);
                                        }}
                                    >
                                        <Trash2 /> {t('Delete section')}
                                    </Button>
                                </div>
                            )}
                        </Card>
                    </div>
                </div>
            </div>
        </>
    );
}

SeatMapDesigner.layout = (page: ReactNode) => <OrganizerLayout title="Seat map designer">{page}</OrganizerLayout>;
