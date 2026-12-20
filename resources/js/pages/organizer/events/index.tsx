import { Head, Link, router, useRemember } from '@inertiajs/react';
import { CalendarDays, Copy, MoreHorizontal, Pencil, Plus, ScanLine, Trash2, XCircle } from 'lucide-react';
import type { ReactNode } from 'react';
import { EventCardCover, EventPlace, PriceTag } from '@/components/event-card';
import { FrozenBadge } from '@/components/organizer/scanner-accounts';
import { Button, buttonVariants } from '@/components/ui/button';
import { Input, NativeSelect } from '@/components/ui/input';
import { Menu, MenuContent, MenuItem, MenuTrigger } from '@/components/ui/menu';
import { Badge, Card, EmptyState } from '@/components/ui/primitives';
import { useConfirm } from '@/hooks/use-confirm';
import { useTrans } from '@/hooks/use-trans';
import OrganizerLayout from '@/layouts/organizer-layout';
import { formatDateRange } from '@/lib/dates';
import type { EventCardData } from '@/lib/discovery';
import { STATUS_BADGE, STATUS_LABEL, type EventStatus } from '@/lib/events';
import { cn } from '@/lib/utils';

interface EventRow extends EventCardData {
    status: EventStatus;
    capacity: number;
    sold: number;
    review_notes: string | null;
    can_cancel: boolean;
    /** Waiting for an admin to confirm or reject the cancellation. */
    cancellation_requested: boolean;
    can_delete: boolean;
    scanners: { id: number; name: string; frozen: boolean }[];
}

const NO_FILTERS = { search: '', status: '', when: '' };

/** Events without dates yet count as upcoming. */
function matches(event: EventRow, filters: typeof NO_FILTERS): boolean {
    const ends = event.ends_at ?? event.starts_at;
    const isPast = ends !== null && new Date(ends).getTime() < Date.now();
    const text = [event.title, event.venue, event.city?.name].filter(Boolean).join(' ').toLowerCase();

    return text.includes(filters.search.trim().toLowerCase()) && (filters.status === '' || event.status === filters.status) && (filters.when === '' || (filters.when === 'past') === isPast);
}

/**
 * Group the organizer's events by status. Drafts without dates appear with upcoming events.
 */
export default function EventsIndex({ events, canManage }: { events: EventRow[]; canManage: boolean }) {
    const { t, locale } = useTrans();
    const [filters, setFilters] = useRemember(NO_FILTERS, 'organizer-events-filters');
    const visible = events.filter((event) => matches(event, filters));
    const statuses = (Object.keys(STATUS_LABEL) as EventStatus[]).filter((status) => events.some((event) => event.status === status));

    const { confirm, confirmation } = useConfirm();

    const remove = (event: EventRow) =>
        confirm({
            title: t('Delete the draft :title?', { title: event.title }),
            description: t('Everything you filled in for this event is removed. You cannot bring it back.'),
            action: (
                <>
                    <Trash2 /> {t('Yes, delete draft')}
                </>
            ),
            destructive: true,
            visit: (options) => router.delete(route('organizer.events.destroy', event.ulid), options),
        });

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
                <div className="mb-4 flex flex-wrap gap-2">
                    <Input type="search" aria-label={t('Search events')} placeholder={t('Event name, venue or city')} value={filters.search} onChange={(e) => setFilters({ ...filters, search: e.target.value })} className="min-w-[16rem] flex-1" />
                    <NativeSelect aria-label={t('Status')} value={filters.status} onChange={(e) => setFilters({ ...filters, status: e.target.value })} className="w-auto">
                        <option value="">{t('All statuses')}</option>
                        {statuses.map((status) => (
                            <option key={status} value={status}>
                                {t(STATUS_LABEL[status])}
                            </option>
                        ))}
                    </NativeSelect>
                    <NativeSelect aria-label={t('Date')} value={filters.when} onChange={(e) => setFilters({ ...filters, when: e.target.value })} className="w-auto">
                        <option value="">{t('All dates')}</option>
                        <option value="upcoming">{t('Upcoming')}</option>
                        <option value="past">{t('Past')}</option>
                    </NativeSelect>
                </div>
            )}
            {events.length > 0 && visible.length === 0 && (
                <EmptyState
                    icon={<CalendarDays />}
                    title={t('No events match')}
                    action={
                        <Button type="button" variant="outline" onClick={() => setFilters(NO_FILTERS)}>
                            {t('Clear filters')}
                        </Button>
                    }
                />
            )}
            {visible.length > 0 && (
                <div className="grid grid-cols-[repeat(auto-fill,minmax(min(100%,17rem),1fr))] gap-4">
                    {visible.map((event) => {
                        const percent = event.capacity > 0 ? Math.round((event.sold / event.capacity) * 100) : 0;

                        return (
                            <Card key={event.ulid} className="group relative flex flex-col overflow-hidden rounded-2xl transition-shadow focus-within:ring-2 focus-within:ring-ring hover:shadow-lg">
                                <EventCardCover event={event}>
                                    <span className="flex rounded-full bg-background/95 shadow-sm">
                                        {event.cancellation_requested ? <Badge variant="warning">{t('Cancellation under review')}</Badge> : <Badge variant={STATUS_BADGE[event.status]}>{t(STATUS_LABEL[event.status])}</Badge>}
                                    </span>
                                </EventCardCover>
                                <div className="flex flex-1 flex-col gap-1.5 p-4">
                                    <h2 className="line-clamp-2 leading-snug font-semibold group-hover:text-primary">
                                        <Link href={route('organizer.events.edit', [event.ulid, 'basics'])} className="outline-none after:absolute after:inset-0">
                                            {event.title}
                                        </Link>
                                    </h2>
                                    <EventPlace event={event} />
                                    <p className="text-sm text-muted-foreground">{event.starts_at ? formatDateRange(event.starts_at, event.ends_at, locale) : t('Date not set')}</p>
                                    {event.scanners.length > 0 && (
                                        <div className="flex flex-wrap items-center gap-1.5 text-sm">
                                            <ScanLine className="size-3.5 text-muted-foreground" aria-label={t('Scanners')} />
                                            {event.scanners.map((scanner) => (
                                                <Badge key={scanner.id} variant="outline" className="gap-1">
                                                    {scanner.name}
                                                    {scanner.frozen && <FrozenBadge className="px-1.5 py-0 text-[0.7rem]" />}
                                                </Badge>
                                            ))}
                                        </div>
                                    )}
                                    {event.review_notes && event.status === 'draft' && <p className="text-sm text-destructive">{t('Changes requested: :notes', { notes: event.review_notes })}</p>}
                                    <div className="mt-auto pt-3 text-sm">
                                        <p className="text-muted-foreground tabular-nums">{t(':sold / :capacity sold', { sold: event.sold.toLocaleString(), capacity: event.capacity.toLocaleString() })}</p>
                                        <div className="mt-1.5 h-1.5 overflow-hidden rounded-full bg-muted">
                                            <div className="h-full rounded-full bg-primary" style={{ width: `${percent}%` }} />
                                        </div>
                                    </div>
                                    <div className="flex min-h-9 items-center justify-between gap-2 pt-1.5">
                                        {event.min_price !== null ? <PriceTag paisa={event.min_price} /> : <span className="text-sm text-muted-foreground">{event.sold_out ? t('Sold out') : t('No tickets yet')}</span>}
                                        {canManage && (
                                            <Menu>
                                                <MenuTrigger className={cn(buttonVariants({ variant: 'ghost', size: 'icon' }), 'relative z-10 -my-1 -mr-2')} aria-label={t('Actions for :title', { title: event.title })}>
                                                    <MoreHorizontal />
                                                </MenuTrigger>
                                                <MenuContent>
                                                    {event.status !== 'cancelled' && event.status !== 'ended' && !event.cancellation_requested && (
                                                        <MenuItem onSelect={() => router.visit(route('organizer.events.edit', [event.ulid, 'basics']))}>
                                                            <Pencil /> {t('Edit')}
                                                        </MenuItem>
                                                    )}
                                                    <MenuItem onSelect={() => router.post(route('organizer.events.duplicate', event.ulid))}>
                                                        <Copy /> {t('Duplicate')}
                                                    </MenuItem>
                                                    {event.can_cancel && (
                                                        <MenuItem onSelect={() => router.visit(route('organizer.events.cancellation', event.ulid))} className="text-destructive">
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
                                    </div>
                                </div>
                            </Card>
                        );
                    })}
                </div>
            )}
            {confirmation}
        </>
    );
}

EventsIndex.layout = (page: ReactNode) => <OrganizerLayout title="Events">{page}</OrganizerLayout>;
