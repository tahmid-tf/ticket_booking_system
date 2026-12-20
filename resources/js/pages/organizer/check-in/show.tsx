import { Head, Link, router, useForm } from '@inertiajs/react';
import { ArrowLeft, CheckCircle2, Clock, Copy, DoorOpen, ScanLine, Trash2, Users, WifiOff, XCircle } from 'lucide-react';
import { useState, type FormEvent } from 'react';
import { CheckInScanner, type ScanResult } from '@/components/organizer/check-in-scanner';
import { Button, buttonVariants } from '@/components/ui/button';
import { Field, Input } from '@/components/ui/input';
import { Card, StatCard } from '@/components/ui/primitives';
import { useLiveReload } from '@/hooks/use-realtime';
import { useConfirm } from '@/hooks/use-confirm';
import { useTrans } from '@/hooks/use-trans';
import OrganizerLayout from '@/layouts/organizer-layout';
import { formatEventDate, formatTime } from '@/lib/dates';
import { cn } from '@/lib/utils';

interface GateRow {
    id: number;
    name: string;
    ticket_type_ids: number[] | null;
}

interface Stats {
    tickets_total: number;
    checked_in: number;
    duplicates: number;
    invalid: number;
    by_type: { name: string; total: number; checked_in: number }[];
    by_gate: { name: string; count: number }[];
    rate: { at: string; count: number }[];
    recent: { ulid: string; result: ScanResult; number: string | null; holder: string | null; gate: string | null; device: string | null; was_offline: boolean; scanned_at: string }[];
}

interface Props {
    event: { ulid: string; title: string; starts_at: string | null };
    /** Null while entry gates are switched off. */
    gates: GateRow[] | null;
    ticketTypes: { id: number; name: string }[];
    stats: Stats;
    canManage: boolean;
    /** Published and ended events only. */
    canScan: boolean;
    watchesOnly: boolean;
    hasEnded: boolean;
    scanUrl: string | null;
}

const REFRESH_MS = 10_000;

function EntryRateChart({ rate }: { rate: Stats['rate'] }) {
    const { t, locale } = useTrans();

    if (rate.length === 0) {
        return <p className="py-10 text-center text-sm text-muted-foreground">{t('Entries per 10 minutes appear here once scanning starts.')}</p>;
    }

    const max = Math.max(...rate.map((bar) => bar.count), 1);
    const width = 600;
    const height = 160;
    const gap = 2;
    // At least 18 slots (three hours), so a few bars do not stretch across the chart.
    const barWidth = width / Math.max(rate.length, 18) - gap;
    const labelEvery = Math.ceil(rate.length / 6);

    return (
        <figure>
            <svg viewBox={`0 0 ${width} ${height + 20}`} className="w-full" role="img" aria-label={t('Entries per 10 minutes')}>
                <line x1={0} x2={width} y1={height} y2={height} className="stroke-border" />
                {rate.map((bar, index) => {
                    const barHeight = (bar.count / max) * (height - 16);
                    const x = index * (barWidth + gap);

                    return (
                        <g key={bar.at}>
                            <rect x={x} y={height - barHeight} width={barWidth} height={barHeight} rx={2} className="fill-primary">
                                <title>{`${formatTime(bar.at, locale)}: ${bar.count}`}</title>
                            </rect>
                            {index % labelEvery === 0 && (
                                <text x={x + barWidth / 2} y={height + 14} textAnchor="middle" className="fill-muted-foreground text-[10px]">
                                    {formatTime(bar.at, locale)}
                                </text>
                            )}
                        </g>
                    );
                })}
                <text x={0} y={10} className="fill-muted-foreground text-[10px]">
                    {t('Peak :count', { count: max })}
                </text>
            </svg>
            <table className="sr-only">
                <caption>{t('Entries per 10 minutes')}</caption>
                <tbody>
                    {rate.map((bar) => (
                        <tr key={bar.at}>
                            <th scope="row">{formatTime(bar.at, locale)}</th>
                            <td>{bar.count}</td>
                        </tr>
                    ))}
                </tbody>
            </table>
        </figure>
    );
}

/**
 * Use an empty selection for unrestricted entry. The server converts it to null so the gate
 * accepts every ticket type.
 */
function GateForm({ eventUlid, ticketTypes, gate, onDone }: { eventUlid: string; ticketTypes: Props['ticketTypes']; gate?: GateRow; onDone?: () => void }) {
    const { t } = useTrans();
    const form = useForm<{ name: string; ticket_type_ids: number[] }>({ name: gate?.name ?? '', ticket_type_ids: gate?.ticket_type_ids ?? [] });

    const submit = (e: FormEvent) => {
        e.preventDefault();
        const options = { preserveScroll: true, onSuccess: () => (gate ? onDone?.() : form.reset()) };
        gate ? form.put(route('organizer.check-in.gates.update', [eventUlid, gate.id]), options) : form.post(route('organizer.check-in.gates.store', eventUlid), options);
    };

    const toggle = (id: number) => form.setData('ticket_type_ids', form.data.ticket_type_ids.includes(id) ? form.data.ticket_type_ids.filter((value) => value !== id) : [...form.data.ticket_type_ids, id]);

    return (
        <form onSubmit={submit} className="grid gap-3">
            <Field label={t('Gate name')} htmlFor={`gate-name-${gate?.id ?? 'new'}`} error={form.errors.name}>
                <Input id={`gate-name-${gate?.id ?? 'new'}`} required maxLength={60} value={form.data.name} onChange={(e) => form.setData('name', e.target.value)} placeholder={t('For example "VIP entrance"')} />
            </Field>
            {ticketTypes.length > 1 && (
                <fieldset>
                    <legend className="text-sm font-medium">{t('Ticket types allowed')}</legend>
                    <p className="text-sm text-muted-foreground">{t('Leave all unticked to allow every ticket type.')}</p>
                    <div className="mt-2 flex flex-wrap gap-x-4 gap-y-2">
                        {ticketTypes.map((type) => (
                            <label key={type.id} className="flex items-center gap-2 text-sm">
                                <input type="checkbox" className="size-4 accent-primary" checked={form.data.ticket_type_ids.includes(type.id)} onChange={() => toggle(type.id)} />
                                {type.name}
                            </label>
                        ))}
                    </div>
                </fieldset>
            )}
            <div className="flex gap-2">
                <Button type="submit" disabled={form.processing}>
                    {gate ? t('Save gate') : t('Add gate')}
                </Button>
                {gate && (
                    <Button type="button" variant="ghost" onClick={onDone}>
                        {t('Cancel')}
                    </Button>
                )}
            </div>
        </form>
    );
}

function GatesCard({ event, gates, ticketTypes, canManage }: Pick<Props, 'event' | 'ticketTypes' | 'canManage'> & { gates: GateRow[] }) {
    const { t } = useTrans();
    const [editing, setEditing] = useState<number | null>(null);
    const { confirm, confirmation } = useConfirm();

    const remove = (gate: GateRow) =>
        confirm({
            title: t('Remove gate ":name"?', { name: gate.name }),
            description: t('Scanners can no longer pick it.'),
            action: (
                <>
                    <Trash2 /> {t('Yes, remove')}
                </>
            ),
            destructive: true,
            visit: (options) => router.delete(route('organizer.check-in.gates.destroy', [event.ulid, gate.id]), options),
        });
    const typeName = (id: number) => ticketTypes.find((type) => type.id === id)?.name ?? '';

    return (
        <Card className="grid gap-4 p-6">
            <div>
                <h2 className="flex items-center gap-2 text-lg font-semibold">
                    <DoorOpen className="size-5" aria-hidden /> {t('Gates')}
                </h2>
                <p className="text-sm text-muted-foreground">{t('Optional. Scanners pick a gate, and warn when a ticket type belongs at another gate.')}</p>
            </div>

            {gates.length > 0 && (
                <ul className="divide-y divide-border rounded-lg border">
                    {gates.map((gate) =>
                        editing === gate.id ? (
                            <li key={gate.id} className="p-4">
                                <GateForm eventUlid={event.ulid} ticketTypes={ticketTypes} gate={gate} onDone={() => setEditing(null)} />
                            </li>
                        ) : (
                            <li key={gate.id} className="flex items-center gap-3 p-3">
                                <div className="min-w-0 flex-1">
                                    <p className="font-medium">{gate.name}</p>
                                    <p className="text-sm text-muted-foreground">{gate.ticket_type_ids ? gate.ticket_type_ids.map(typeName).join(', ') : t('All ticket types')}</p>
                                </div>
                                {canManage && (
                                    <>
                                        <Button variant="ghost" size="sm" onClick={() => setEditing(gate.id)}>
                                            {t('Edit')}
                                        </Button>
                                        <Button
                                            variant="ghost"
                                            size="icon"
                                            aria-label={t('Remove :name', { name: gate.name })}
                                            onClick={() => remove(gate)}
                                        >
                                            <Trash2 />
                                        </Button>
                                    </>
                                )}
                            </li>
                        ),
                    )}
                </ul>
            )}

            {canManage && <GateForm eventUlid={event.ulid} ticketTypes={ticketTypes} />}
            {confirmation}
        </Card>
    );
}

/**
 * Track arrivals and check tickets for one event. Team members can view the counts even when
 * they lack permission to scan.
 */
export default function CheckInShow({ event, gates, ticketTypes, stats, canManage, canScan, hasEnded, watchesOnly, scanUrl }: Props) {
    const { t, locale } = useTrans();
    useLiveReload({ only: ['stats'], channel: `organizer.event.${event.ulid}`, event: 'check-in.recorded', private: true, interval: REFRESH_MS });

    const resultText: Record<ScanResult, string> = {
        valid: t('Checked in'),
        already_used: t('Already checked in'),
        invalid: t('Not a valid ticket'),
        wrong_event: t('Wrong event'),
        expired: t('Code expired'),
        void: t('Ticket cancelled'),
        event_ended: t('Event has ended'),
    };

    return (
        <OrganizerLayout title={t('Check-in')}>
            <Head title={t('Check-in: :event', { event: event.title })} />

            <div className="grid grid-cols-1 gap-6">
                <div className="flex flex-wrap items-start justify-between gap-4">
                    <div>
                        <Link href={route('organizer.check-in.index')} className="inline-flex items-center gap-1 text-sm text-muted-foreground hover:text-foreground">
                            <ArrowLeft className="size-4" aria-hidden /> {t('All events')}
                        </Link>
                        <h1 className="mt-1 text-2xl font-bold">{event.title}</h1>
                        {event.starts_at && (
                            <p className="text-sm text-muted-foreground">
                                {formatEventDate(event.starts_at, locale)} · {formatTime(event.starts_at, locale)} · {t('Updates every 10 seconds')}
                            </p>
                        )}
                    </div>
                    {scanUrl && (
                        <div className="flex gap-2">
                            <Button variant="outline" onClick={() => navigator.clipboard?.writeText(scanUrl)}>
                                <Copy /> {t('Copy scanner link')}
                            </Button>
                            <a href={scanUrl} className={buttonVariants()}>
                                <ScanLine /> {t('Open scanner')}
                            </a>
                        </div>
                    )}
                </div>

                {canScan ? (
                    <CheckInScanner eventUlid={event.ulid} />
                ) : (
                    <Card className="p-6 text-sm text-muted-foreground">
                        {watchesOnly
                            ? t('You can watch check-in here. Owners and gate staff scan tickets.')
                            : hasEnded
                              ? t('This event has ended, so check-in is closed. You can still see who came below.')
                              : t('Check-in opens once this event is published.')}
                    </Card>
                )}

                <div className="grid grid-cols-2 gap-3 sm:gap-4 lg:grid-cols-4">
                    <StatCard label={t('Checked in')} value={`${stats.checked_in.toLocaleString()} / ${stats.tickets_total.toLocaleString()}`} icon={<Users />} />
                    <StatCard label={t('Not checked in')} value={(stats.tickets_total - stats.checked_in).toLocaleString()} icon={<Clock />} />
                    <StatCard label={t('Repeat scans')} value={stats.duplicates.toLocaleString()} icon={<Copy />} />
                    <StatCard label={t('Rejected')} value={stats.invalid.toLocaleString()} icon={<XCircle />} />
                </div>

                <div className="grid grid-cols-1 gap-6 lg:grid-cols-3">
                    <Card className="p-6 lg:col-span-2">
                        <h2 className="mb-4 text-lg font-semibold">{t('Entry rate')}</h2>
                        <EntryRateChart rate={stats.rate} />
                    </Card>

                    <Card className="grid content-start gap-5 p-6">
                        <div>
                            <h2 className="mb-3 text-lg font-semibold">{t('By ticket type')}</h2>
                            <ul className="grid gap-3">
                                {stats.by_type.map((type) => (
                                    <li key={type.name}>
                                        <div className="flex justify-between text-sm">
                                            <span>{type.name}</span>
                                            <span className="tabular-nums text-muted-foreground">
                                                {type.checked_in} / {type.total}
                                            </span>
                                        </div>
                                        <div className="mt-1 h-2 overflow-hidden rounded-full bg-muted">
                                            <div className="h-full bg-primary" style={{ width: `${type.total ? (type.checked_in / type.total) * 100 : 0}%` }} />
                                        </div>
                                    </li>
                                ))}
                            </ul>
                        </div>
                        {gates && (
                            <div>
                                <h2 className="mb-3 text-lg font-semibold">{t('By gate')}</h2>
                                {stats.by_gate.length === 0 ? (
                                    <p className="text-sm text-muted-foreground">{t('No entries yet.')}</p>
                                ) : (
                                    <ul className="grid gap-1 text-sm">
                                        {stats.by_gate.map((gate) => (
                                            <li key={gate.name} className="flex justify-between">
                                                <span>{gate.name}</span>
                                                <span className="font-semibold tabular-nums">{gate.count}</span>
                                            </li>
                                        ))}
                                    </ul>
                                )}
                            </div>
                        )}
                    </Card>
                </div>

                <div className={cn('grid grid-cols-1 gap-6', gates && 'lg:grid-cols-2')}>
                    <Card className="p-6">
                        <h2 className="mb-3 text-lg font-semibold">{t('Latest scans')}</h2>
                        {stats.recent.length === 0 ? (
                            <p className="text-sm text-muted-foreground">{t('No scans yet.')}</p>
                        ) : (
                            <ul className="divide-y divide-border text-sm">
                                {stats.recent.map((scan) => (
                                    <li key={scan.ulid} className="flex items-center gap-3 py-2">
                                        {scan.result === 'valid' ? <CheckCircle2 className="size-4 shrink-0 text-success" aria-hidden /> : <XCircle className="size-4 shrink-0 text-destructive" aria-hidden />}
                                        <div className="min-w-0 flex-1">
                                            <p className={cn('truncate font-medium', scan.result !== 'valid' && 'text-destructive')}>{resultText[scan.result]}</p>
                                            <p className="truncate text-muted-foreground">{[scan.number, scan.holder, scan.gate, scan.device].filter(Boolean).join(' · ')}</p>
                                        </div>
                                        {scan.was_offline && <WifiOff className="size-4 text-muted-foreground" aria-label={t('Scanned offline')} />}
                                        <span className="tabular-nums text-muted-foreground">{formatTime(scan.scanned_at, locale)}</span>
                                    </li>
                                ))}
                            </ul>
                        )}
                    </Card>

                    {gates && <GatesCard event={event} gates={gates} ticketTypes={ticketTypes} canManage={canManage} />}
                </div>
            </div>
        </OrganizerLayout>
    );
}
