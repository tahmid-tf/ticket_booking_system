import { Head, Link, router, useForm } from '@inertiajs/react';
import { AlertTriangle, CalendarDays, MapPin, ScanLine, UserCheck, X } from 'lucide-react';
import { useState, type FormEvent, type ReactNode } from 'react';
import { FrozenBadge } from '@/components/organizer/scanner-accounts';
import { ViewOnlyNotice } from '@/components/organizer/view-only-notice';
import { Button } from '@/components/ui/button';
import { Dialog, DialogContent } from '@/components/ui/overlay';
import { Badge, Card, EmptyState } from '@/components/ui/primitives';
import { useTrans } from '@/hooks/use-trans';
import OrganizerLayout from '@/layouts/organizer-layout';
import { formatEventDate } from '@/lib/dates';
import { cn } from '@/lib/utils';

interface AssignmentEvent {
    ulid: string;
    title: string;
    starts_at: string;
    status: string;
    venue: string | null;
    scanner_ids: number[];
}

interface Scanner {
    id: number;
    name: string;
    email: string | null;
    is_account: boolean;
    frozen: boolean;
    busy_at: { ulid: string; title: string }[];
}

/**
 * Start with assigned scanners who are still on the team. Save the complete selection
 * because the server replaces the event's assignment list.
 */
function AssignDialog({ event, scanners, onClose }: { event: AssignmentEvent; scanners: Scanner[]; onClose: () => void }) {
    const { t } = useTrans();
    const form = useForm<{ scanner_ids: number[] }>({ scanner_ids: event.scanner_ids.filter((id) => scanners.some((scanner) => scanner.id === id)) });

    const toggle = (id: number) => form.setData('scanner_ids', form.data.scanner_ids.includes(id) ? form.data.scanner_ids.filter((current) => current !== id) : [...form.data.scanner_ids, id]);

    const submit = (submitEvent: FormEvent) => {
        submitEvent.preventDefault();
        form.put(route('organizer.scanner-assignments.update', event.ulid), { preserveScroll: true, onSuccess: onClose });
    };

    return (
        <Dialog open onOpenChange={(open) => !open && onClose()}>
            <DialogContent title={t('Scanners for :event', { event: event.title })} description={t('Only the scanners you tick can check tickets in at this event.')}>
                <form onSubmit={submit} className="grid gap-4">
                    <ul className="max-h-[50dvh] divide-y overflow-y-auto rounded-lg border">
                        {scanners.map((scanner) => {
                            const elsewhere = scanner.busy_at.find((other) => other.ulid !== event.ulid);
                            const checked = form.data.scanner_ids.includes(scanner.id);

                            return (
                                <li key={scanner.id}>
                                    <label className={cn('flex items-center gap-3 px-4 py-3', elsewhere && !checked ? 'cursor-not-allowed opacity-60' : 'cursor-pointer hover:bg-muted/50')}>
                                        <input type="checkbox" className="size-4 accent-primary" checked={checked} disabled={!!elsewhere && !checked} onChange={() => toggle(scanner.id)} />
                                        <span className="min-w-0 flex-1">
                                            <span className="flex flex-wrap items-center gap-2 font-medium">
                                            {scanner.name}
                                            {scanner.frozen && <FrozenBadge />}
                                        </span>
                                            {scanner.email && <span className="block truncate font-mono text-xs text-muted-foreground">{scanner.email}</span>}
                                            {elsewhere && <span className="block text-xs text-muted-foreground">{t('Working at :event', { event: elsewhere.title })}</span>}
                                        </span>
                                        {!scanner.is_account && <Badge variant="secondary">{t('Invited')}</Badge>}
                                    </label>
                                </li>
                            );
                        })}
                    </ul>
                    {Object.entries(form.errors)
                        .filter(([key]) => key.startsWith('scanner_ids'))
                        .map(([key, message]) => (
                            <p key={key} className="text-sm text-destructive">
                                {message}
                            </p>
                        ))}
                    <div className="flex items-center justify-between gap-2">
                        <p className="text-sm text-muted-foreground">{t(':count selected', { count: form.data.scanner_ids.length })}</p>
                        <div className="flex gap-2">
                            <Button type="button" variant="outline" onClick={onClose}>
                                {t('Cancel')}
                            </Button>
                            <Button type="submit" disabled={form.processing}>
                                {t('Save')}
                            </Button>
                        </div>
                    </div>
                </form>
            </DialogContent>
        </Dialog>
    );
}

/**
 * Asks before taking one scanner off an event, since they lose access to its check-in straight away.
 */
function DetachDialog({ event, scanner, onClose }: { event: AssignmentEvent; scanner: Scanner; onClose: () => void }) {
    const { t } = useTrans();
    const [processing, setProcessing] = useState(false);

    const detach = () =>
        router.put(
            route('organizer.scanner-assignments.update', event.ulid),
            { scanner_ids: event.scanner_ids.filter((id) => id !== scanner.id) },
            { preserveScroll: true, onStart: () => setProcessing(true), onFinish: () => setProcessing(false), onSuccess: onClose },
        );

    return (
        <Dialog open onOpenChange={(open) => !open && onClose()}>
            <DialogContent title={t('Remove :name from this event?', { name: scanner.name })}>
                <div className="flex gap-3 rounded-lg border border-destructive/30 bg-destructive/10 p-4 text-sm">
                    <AlertTriangle className="size-5 shrink-0 text-destructive" aria-hidden />
                    <p>{t(':name will no longer be able to check tickets in at :event. You can assign them again later.', { name: scanner.name, event: event.title })}</p>
                </div>
                <div className="mt-4 flex justify-end gap-2">
                    <Button variant="outline" onClick={onClose}>
                        {t('Cancel')}
                    </Button>
                    <Button variant="destructive" onClick={detach} disabled={processing}>
                        {t('Remove scanner')}
                    </Button>
                </div>
            </DialogContent>
        </Dialog>
    );
}

/**
 * Assign gate staff to events. Removing an assignment ends that scanner's access to the
 * event.
 */
export default function ScannerAssignments({ events, scanners, canManage }: { events: AssignmentEvent[]; scanners: Scanner[]; canManage: boolean }) {
    const { t, locale } = useTrans();
    const [editing, setEditing] = useState<AssignmentEvent | null>(null);
    const [detaching, setDetaching] = useState<{ event: AssignmentEvent; scanner: Scanner } | null>(null);
    const byId = new Map(scanners.map((scanner) => [scanner.id, scanner]));

    return (
        <>
            <Head title={t('Scanner assignments')} />
            <div className="grid max-w-4xl gap-6">
                {!canManage && <ViewOnlyNotice />}
                <p className="text-sm text-muted-foreground">
                    {t('Pick which scanner staff work each event. Scanners only see and check in at the events they are assigned to; owners, and managers allowed to scan, can check in anywhere.')}
                </p>

                {scanners.length === 0 ? (
                    <EmptyState
                        icon={<ScanLine />}
                        title={t('No scanner staff yet')}
                        body={t('Generate scanner accounts first.')}
                        action={
                            <Link href={route('organizer.team')} className="font-semibold text-primary hover:underline">
                                {t('Go to Staff accounts')}
                            </Link>
                        }
                    />
                ) : events.length === 0 ? (
                    <EmptyState icon={<CalendarDays />} title={t('No upcoming events')} body={t('Events show up here until a week after they end.')} />
                ) : (
                    <ul className="grid gap-4">
                        {events.map((event) => (
                            <li key={event.ulid}>
                                <Card className="flex flex-wrap items-start gap-4 p-5">
                                    <div className="min-w-[12rem] flex-1">
                                        <p className="font-semibold">{event.title}</p>
                                        <p className="mt-1 flex flex-wrap items-center gap-x-3 gap-y-1 text-sm text-muted-foreground">
                                            <span className="inline-flex items-center gap-1">
                                                <CalendarDays className="size-3.5" aria-hidden /> {formatEventDate(event.starts_at, locale)}
                                            </span>
                                            {event.venue && (
                                                <span className="inline-flex items-center gap-1">
                                                    <MapPin className="size-3.5" aria-hidden /> {event.venue}
                                                </span>
                                            )}
                                        </p>
                                        {event.scanner_ids.filter((id) => byId.has(id)).length === 0 ? (
                                            <p className="mt-3 text-sm text-muted-foreground">{t('No scanners assigned. Only owners, and managers allowed to scan, can check people in.')}</p>
                                        ) : (
                                            <ul className="mt-3 flex flex-wrap gap-1.5">
                                                {event.scanner_ids
                                                    .filter((id) => byId.has(id))
                                                    .map((id) => (
                                                        <li key={id}>
                                                            <Badge variant="outline" className="gap-1 pr-1">
                                                                {byId.get(id)?.name}
                                                                {byId.get(id)?.frozen && <FrozenBadge className="px-1.5 py-0 text-[0.7rem]" />}
                                                                {canManage && (
                                                                <button
                                                                    type="button"
                                                                    onClick={() => setDetaching({ event, scanner: byId.get(id)! })}
                                                                    className="grid size-5 place-items-center rounded-full text-muted-foreground hover:bg-destructive/15 hover:text-destructive"
                                                                    aria-label={t('Remove :name from :event', { name: byId.get(id)?.name ?? '', event: event.title })}
                                                                >
                                                                    <X className="size-3.5" />
                                                                </button>
                                                                )}
                                                            </Badge>
                                                        </li>
                                                    ))}
                                            </ul>
                                        )}
                                    </div>
                                    {canManage && (
                                        <Button variant="outline" size="sm" onClick={() => setEditing(event)}>
                                            <UserCheck /> {t('Assign scanners')}
                                        </Button>
                                    )}
                                </Card>
                            </li>
                        ))}
                    </ul>
                )}
            </div>

            {detaching && <DetachDialog event={detaching.event} scanner={detaching.scanner} onClose={() => setDetaching(null)} />}
            {editing && <AssignDialog event={editing} scanners={scanners} onClose={() => setEditing(null)} />}
        </>
    );
}

ScannerAssignments.layout = (page: ReactNode) => <OrganizerLayout title="Scanner assignments">{page}</OrganizerLayout>;
