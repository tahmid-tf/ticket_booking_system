import { Head, Link, router, useForm } from '@inertiajs/react';
import { CalendarDays, Copy, MoreHorizontal, Pencil, Plus, Trash2, XCircle } from 'lucide-react';
import { useState, type ReactNode } from 'react';
import { EventPoster } from '@/components/event-card';
import { Button, buttonVariants } from '@/components/ui/button';
import { Field } from '@/components/ui/input';
import { Menu, MenuContent, MenuItem, MenuTrigger } from '@/components/ui/menu';
import { Dialog, DialogContent } from '@/components/ui/overlay';
import { Badge, Card, EmptyState } from '@/components/ui/primitives';
import { useTrans } from '@/hooks/use-trans';
import OrganizerLayout from '@/layouts/organizer-layout';
import { formatEventDate, formatTime } from '@/lib/dates';
import { STATUS_BADGE, STATUS_LABEL, type EventStatus } from '@/lib/events';

interface EventRow {
    ulid: string;
    slug: string;
    title: string;
    status: EventStatus;
    starts_at: string | null;
    venue: string | null;
    cover_url: string | null;
    hue: number | null;
    capacity: number;
    sold: number;
    review_notes: string | null;
    can_delete: boolean;
}

function CancelDialog({ event, onClose }: { event: EventRow | null; onClose: () => void }) {
    const { t } = useTrans();
    const form = useForm({ reason: '' });

    const submit = () => {
        if (event) {
            form.post(route('organizer.events.cancel', event.ulid), { onSuccess: () => { form.reset(); onClose(); } });
        }
    };

    return (
        <Dialog open={event !== null} onOpenChange={(open) => !open && onClose()}>
            <DialogContent title={t('Cancel :title?', { title: event?.title ?? '' })} description={t('Sales stop now and every ticket holder is refunded in full, including fees. This cannot be undone.')} className="max-w-lg">
                <div className="grid gap-4">
                    <Field label={t('Reason (sent to ticket holders)')} htmlFor="cancel-reason" error={form.errors.reason}>
                        <textarea id="cancel-reason" rows={4} value={form.data.reason} onChange={(e) => form.setData('reason', e.target.value)} className="w-full rounded-lg border border-input bg-background p-3 text-sm outline-none focus-visible:border-ring focus-visible:ring-3 focus-visible:ring-ring/25" />
                    </Field>
                    <div className="flex justify-end gap-2">
                        <Button type="button" variant="outline" onClick={onClose}>
                            {t('Keep the event')}
                        </Button>
                        <Button type="button" variant="destructive" onClick={submit} disabled={form.processing || form.data.reason.trim().length < 10}>
                            {t('Cancel event and refund')}
                        </Button>
                    </div>
                </div>
            </DialogContent>
        </Dialog>
    );
}

export default function EventsIndex({ events, canManage }: { events: EventRow[]; canManage: boolean }) {
    const { t, locale } = useTrans();
    const [cancelling, setCancelling] = useState<EventRow | null>(null);

    const remove = (event: EventRow) => {
        if (window.confirm(t('Delete the draft :title?', { title: event.title }))) {
            router.delete(route('organizer.events.destroy', event.ulid));
        }
    };

    return (
        <>
            <Head title={t('Events')} />
            {events.length === 0 ? (
                <EmptyState
                    icon={<CalendarDays />}
                    title={t('No events yet')}
                    body={t('Set up your first event in a few minutes. You can save a draft and come back any time.')}
                    action={
                        canManage && (
                            <Link href={route('organizer.events.create')} className={buttonVariants()}>
                                <Plus /> {t('Create event')}
                            </Link>
                        )
                    }
                />
            ) : (
                <div className="grid gap-3">
                    {events.map((event) => {
                        const live = event.status === 'published' || event.status === 'in_review';
                        const percent = event.capacity > 0 ? Math.round((event.sold / event.capacity) * 100) : 0;

                        return (
                            <Card key={event.ulid} className="flex flex-wrap items-center gap-4 p-4">
                                <div className="aspect-video w-28 shrink-0 overflow-hidden rounded-lg bg-muted">{event.cover_url ? <img src={event.cover_url} alt="" className="size-full object-cover" /> : <EventPoster title={event.title} hue={event.hue} size="sm" className="size-full" />}</div>
                                <div className="min-w-0 flex-1">
                                    <div className="flex flex-wrap items-center gap-2">
                                        <Link href={route('organizer.events.edit', [event.ulid, 'basics'])} className="truncate font-semibold hover:underline">
                                            {event.title}
                                        </Link>
                                        <Badge variant={STATUS_BADGE[event.status]}>{t(STATUS_LABEL[event.status])}</Badge>
                                    </div>
                                    <p className="mt-1 text-sm text-muted-foreground">
                                        {event.starts_at ? `${formatEventDate(event.starts_at, locale)}, ${formatTime(event.starts_at, locale)}` : t('Date not set')}
                                        {event.venue && ` · ${event.venue}`}
                                    </p>
                                    {event.review_notes && event.status === 'draft' && <p className="mt-1 text-sm text-destructive">{t('Changes requested: :notes', { notes: event.review_notes })}</p>}
                                </div>
                                <div className="w-36 text-sm">
                                    <p className="tabular-nums">{t(':sold / :capacity sold', { sold: event.sold.toLocaleString(), capacity: event.capacity.toLocaleString() })}</p>
                                    <div className="mt-1 h-1.5 overflow-hidden rounded-full bg-muted">
                                        <div className="h-full rounded-full bg-primary" style={{ width: `${percent}%` }} />
                                    </div>
                                </div>
                                {canManage && (
                                    <Menu>
                                        <MenuTrigger className={buttonVariants({ variant: 'ghost', size: 'icon' })} aria-label={t('Actions for :title', { title: event.title })}>
                                            <MoreHorizontal />
                                        </MenuTrigger>
                                        <MenuContent>
                                            {event.status !== 'cancelled' && event.status !== 'ended' && (
                                                <MenuItem onSelect={() => router.visit(route('organizer.events.edit', [event.ulid, 'basics']))}>
                                                    <Pencil /> {t('Edit')}
                                                </MenuItem>
                                            )}
                                            <MenuItem onSelect={() => router.post(route('organizer.events.duplicate', event.ulid))}>
                                                <Copy /> {t('Duplicate')}
                                            </MenuItem>
                                            {live && (
                                                <MenuItem onSelect={() => setCancelling(event)} className="text-destructive">
                                                    <XCircle /> {t('Cancel event')}
                                                </MenuItem>
                                            )}
                                            {event.can_delete && (
                                                <MenuItem onSelect={() => remove(event)} className="text-destructive">
                                                    <Trash2 /> {t('Delete draft')}
                                                </MenuItem>
                                            )}
                                        </MenuContent>
                                    </Menu>
                                )}
                            </Card>
                        );
                    })}
                </div>
            )}
            <CancelDialog event={cancelling} onClose={() => setCancelling(null)} />
        </>
    );
}

EventsIndex.layout = (page: ReactNode) => <OrganizerLayout title="Events">{page}</OrganizerLayout>;
