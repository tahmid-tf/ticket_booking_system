import { Head, Link, router } from '@inertiajs/react';
import { Search, Tag, Ticket, Trash2, UserPlus } from 'lucide-react';
import { useState, type FormEvent } from 'react';
import { DeleteTicketDialog, type DeletableTicket } from '@/components/organizer/delete-ticket-dialog';
import { CustomEntryLabel, OrderStatusBadge } from '@/components/organizer/status-badges';
import { Pagination, type Paginated } from '@/components/pagination';
import { Button, buttonVariants } from '@/components/ui/button';
import { Input, NativeSelect } from '@/components/ui/input';
import { Badge, Card, EmptyState } from '@/components/ui/primitives';
import { useTrans } from '@/hooks/use-trans';
import OrganizerLayout from '@/layouts/organizer-layout';
import { formatEventDate, formatTime } from '@/lib/dates';
import { formatMoney } from '@/lib/money';
import { cn } from '@/lib/utils';

interface OrderRow {
    ulid: string;
    reference: string;
    buyer: string | null;
    contact: string | null;
    event: string;
    tickets: number;
    total: number;
    gateway: string | null;
    custom_entry: boolean;
    entered_by: string | null;
    remarks: string | null;
    ticket_numbers: { number: string; status: 'valid' | 'used' | 'void' | 'transferred' | 'deleted' }[];
    deletable_tickets: DeletableTicket[];
    status: string;
    paid_at: string | null;
}

interface Props {
    orders: Paginated<OrderRow>;
    filters: { search: string; event: string; status: string; tickets: string };
    events: { ulid: string; title: string }[];
    canAddCustomEntries: boolean;
    canDeleteTickets: boolean;
    canRequestDeletion: boolean;
}

/**
 * Find orders by buyer, ticket or reference. Organizers can also filter for entries added by
 * hand.
 */
export default function OrdersIndex({ orders, filters, events, canAddCustomEntries, canDeleteTickets, canRequestDeletion }: Props) {
    const showsTicketActions = canDeleteTickets || canRequestDeletion;
    const { t, locale } = useTrans();
    const [search, setSearch] = useState(filters.search);
    const [deletingFrom, setDeletingFrom] = useState<OrderRow | null>(null);

    const apply = (changes: Partial<Props['filters']>) => {
        const next = { ...filters, search, ...changes };
        router.get(route('organizer.orders.index'), Object.fromEntries(Object.entries(next).filter(([, value]) => value !== '')), { preserveState: true, preserveScroll: true, replace: true });
    };

    return (
        <OrganizerLayout title={t('Orders')}>
            <Head title={t('Orders')} />

            <div className="grid gap-4">
                <div className="flex flex-wrap items-center gap-2">
                    <form
                        className="flex min-w-[16rem] flex-1 gap-2 lg:basis-full"
                        onSubmit={(e: FormEvent) => {
                            e.preventDefault();
                            apply({});
                        }}
                    >
                        <Input aria-label={t('Search orders')} placeholder={t('Order reference, name, phone, email or ticket number')} value={search} onChange={(e) => setSearch(e.target.value)} />
                        <Button type="submit" variant="outline" aria-label={t('Search')}>
                            <Search />
                        </Button>
                    </form>
                    <NativeSelect aria-label={t('Event')} value={filters.event} onChange={(e) => apply({ event: e.target.value })} className="w-auto max-w-[16rem]">
                        <option value="">{t('All events')}</option>
                        {events.map((event) => (
                            <option key={event.ulid} value={event.ulid}>
                                {event.title}
                            </option>
                        ))}
                    </NativeSelect>
                    <NativeSelect aria-label={t('Status')} value={filters.status} onChange={(e) => apply({ status: e.target.value })} className="w-auto">
                        <option value="">{t('All statuses')}</option>
                        <option value="paid">{t('Paid')}</option>
                        <option value="custom_entry">{t('Custom entry')}</option>
                    </NativeSelect>
                    <NativeSelect aria-label={t('Tickets')} value={filters.tickets} onChange={(e) => apply({ tickets: e.target.value })} className="w-auto">
                        <option value="">{t('All tickets')}</option>
                        <option value="deleted">{t('Deleted tickets')}</option>
                    </NativeSelect>
                    <Link href={route('organizer.promo-codes.index')} className="inline-flex items-center gap-1.5 px-2 text-sm font-medium text-primary hover:underline">
                        <Tag className="size-4" aria-hidden /> {t('Promo codes')}
                    </Link>
                    {canAddCustomEntries && (
                        <Link href={route('organizer.orders.custom', filters.event ? { event: filters.event } : {})} className={buttonVariants({ size: 'sm' })}>
                            <UserPlus /> {t('Add custom entry')}
                        </Link>
                    )}
                </div>

                {orders.data.length === 0 ? (
                    <EmptyState icon={<Ticket />} title={filters.search || filters.event || filters.status || filters.tickets ? t('No orders match') : t('No orders yet')} body={t('Paid and refunded orders appear here.')} />
                ) : (
                    <Card className="overflow-hidden">
                        <div className="relative overflow-x-auto">
                            <table className="w-full min-w-[48rem] text-sm">
                                <thead className="border-b bg-muted/40 text-left text-muted-foreground">
                                    <tr>
                                        <th scope="col" className="px-4 py-2.5 font-medium">{t('Order')}</th>
                                        <th scope="col" className="px-4 py-2.5 font-medium">{t('Buyer')}</th>
                                        <th scope="col" className="px-4 py-2.5 font-medium">{t('Event')}</th>
                                        <th scope="col" className="px-4 py-2.5 font-medium">{t('Tickets')}</th>
                                        <th scope="col" className="px-4 py-2.5 text-right font-medium">{t('Total')}</th>
                                        <th scope="col" className="px-4 py-2.5 font-medium">{t('Status')}</th>
                                        <th scope="col" className="px-4 py-2.5 font-medium">{t('Paid')}</th>
                                        {showsTicketActions && (
                                            <th scope="col" className="px-4 py-2.5">
                                                <span className="sr-only">{t('Actions')}</span>
                                            </th>
                                        )}
                                    </tr>
                                </thead>
                                <tbody className="divide-y">
                                    {orders.data.map((order) => (
                                        <tr key={order.ulid} className="hover:bg-muted/30">
                                            <td className="px-4 py-3">
                                                <Link href={route('organizer.orders.show', order.ulid)} className="font-mono text-xs font-semibold hover:underline">
                                                    #{order.reference}
                                                </Link>
                                            </td>
                                            <td className="px-4 py-3">
                                                {order.buyer ?? '—'}
                                                {order.contact && <span className="block text-xs text-muted-foreground">{order.contact}</span>}
                                            </td>
                                            <td className="max-w-[12rem] truncate px-4 py-3" title={order.event}>
                                                {order.event}
                                            </td>
                                            <td className="px-4 py-3">
                                                <ul className="flex max-w-[11rem] flex-wrap gap-1.5" aria-label={t(':count tickets', { count: order.tickets })}>
                                                    {order.ticket_numbers.map((ticket) => (
                                                        <li key={ticket.number} className="inline-flex items-center gap-1 whitespace-nowrap">
                                                            <span className={cn('font-mono text-xs font-semibold', (ticket.status === 'deleted' || ticket.status === 'void') && 'text-muted-foreground line-through')}>{ticket.number}</span>
                                                            {ticket.status === 'deleted' && <Badge variant="destructive">{t('Deleted')}</Badge>}
                                                            {ticket.status === 'void' && <Badge variant="secondary">{t('Void')}</Badge>}
                                                        </li>
                                                    ))}
                                                </ul>
                                            </td>
                                            <td className="px-4 py-3 text-right tabular-nums">{formatMoney(order.total, { locale })}</td>
                                            <td className="px-4 py-3">
                                                <OrderStatusBadge status={order.status} />
                                            </td>
                                            <td className="px-4 py-3 text-muted-foreground">
                                                {order.paid_at && (
                                                    <>
                                                        <span className="block whitespace-nowrap">{formatEventDate(order.paid_at, locale)}</span>
                                                        <span className="block text-xs whitespace-nowrap">{formatTime(order.paid_at, locale)}</span>
                                                        {order.custom_entry ? (
                                                            <span className="mt-1 block">
                                                                <CustomEntryLabel by={order.entered_by} />
                                                                {order.remarks && (
                                                                    <span className="mt-0.5 block max-w-[14rem] truncate text-xs" title={order.remarks}>
                                                                        {order.remarks}
                                                                    </span>
                                                                )}
                                                            </span>
                                                        ) : (
                                                            order.gateway && <span className="block text-xs">{order.gateway}</span>
                                                        )}
                                                    </>
                                                )}
                                            </td>
                                            {showsTicketActions && (
                                                <td className="px-4 py-3 text-right">
                                                    {canDeleteTickets && order.deletable_tickets.length > 0 && (
                                                        <Button variant="ghost" size="sm" className="text-destructive hover:text-destructive" onClick={() => setDeletingFrom(order)} aria-label={t('Delete a ticket from order #:reference', { reference: order.reference })}>
                                                            <Trash2 /> {t('Delete ticket')}
                                                        </Button>
                                                    )}
                                                    {canRequestDeletion && order.deletable_tickets.some((ticket) => !ticket.deletion_requested) && (
                                                        <Button variant="ghost" size="sm" className="text-destructive hover:text-destructive" onClick={() => setDeletingFrom(order)} aria-label={t('Ask to delete a ticket from order #:reference', { reference: order.reference })}>
                                                            <Trash2 /> {t('Request deletion')}
                                                        </Button>
                                                    )}
                                                    {order.deletable_tickets.some((ticket) => ticket.deletion_requested) && (
                                                        <Badge variant="warning" className="whitespace-nowrap">
                                                            {t('Deletion requested')}
                                                        </Badge>
                                                    )}
                                                </td>
                                            )}
                                        </tr>
                                    ))}
                                </tbody>
                            </table>
                        </div>
                    </Card>
                )}

                <Pagination page={orders} />
            </div>

            {deletingFrom && <DeleteTicketDialog orderUlid={deletingFrom.ulid} tickets={deletingFrom.deletable_tickets} open asRequest={!canDeleteTickets} onClose={() => setDeletingFrom(null)} />}
        </OrganizerLayout>
    );
}
