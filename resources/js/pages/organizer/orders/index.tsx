import { Head, Link, router } from '@inertiajs/react';
import { Search, Tag, Ticket } from 'lucide-react';
import { useState, type FormEvent } from 'react';
import { OrderStatusBadge } from '@/components/organizer/status-badges';
import { Pagination, type Paginated } from '@/components/pagination';
import { Button } from '@/components/ui/button';
import { Input, NativeSelect } from '@/components/ui/input';
import { Card, EmptyState } from '@/components/ui/primitives';
import { useTrans } from '@/hooks/use-trans';
import OrganizerLayout from '@/layouts/organizer-layout';
import { formatEventDate, formatTime } from '@/lib/dates';
import { formatMoney } from '@/lib/money';

interface OrderRow {
    ulid: string;
    reference: string;
    buyer: string | null;
    contact: string | null;
    event: string;
    tickets: number;
    total: number;
    gateway: string | null;
    status: string;
    paid_at: string | null;
}

interface Props {
    orders: Paginated<OrderRow>;
    filters: { search: string; event: string; status: string };
    events: { ulid: string; title: string }[];
}

export default function OrdersIndex({ orders, filters, events }: Props) {
    const { t, locale } = useTrans();
    const [search, setSearch] = useState(filters.search);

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
                        className="flex min-w-[16rem] flex-1 gap-2"
                        onSubmit={(e: FormEvent) => {
                            e.preventDefault();
                            apply({});
                        }}
                    >
                        <Input aria-label={t('Search orders')} placeholder={t('Order reference, name, phone, email or ticket code')} value={search} onChange={(e) => setSearch(e.target.value)} />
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
                        <option value="partially_refunded">{t('Partly refunded')}</option>
                        <option value="refunded">{t('Refunded')}</option>
                    </NativeSelect>
                    <Link href={route('organizer.promo-codes.index')} className="inline-flex items-center gap-1.5 px-2 text-sm font-medium text-primary hover:underline">
                        <Tag className="size-4" aria-hidden /> {t('Promo codes')}
                    </Link>
                </div>

                {orders.data.length === 0 ? (
                    <EmptyState icon={<Ticket />} title={filters.search || filters.event || filters.status ? t('No orders match') : t('No orders yet')} body={t('Paid and refunded orders appear here.')} />
                ) : (
                    <Card className="overflow-hidden">
                        <div className="overflow-x-auto">
                            <table className="w-full min-w-[48rem] text-sm">
                                <thead className="border-b bg-muted/40 text-left text-muted-foreground">
                                    <tr>
                                        <th scope="col" className="px-4 py-2.5 font-medium">{t('Order')}</th>
                                        <th scope="col" className="px-4 py-2.5 font-medium">{t('Buyer')}</th>
                                        <th scope="col" className="px-4 py-2.5 font-medium">{t('Event')}</th>
                                        <th scope="col" className="px-4 py-2.5 text-right font-medium">{t('Tickets')}</th>
                                        <th scope="col" className="px-4 py-2.5 text-right font-medium">{t('Total')}</th>
                                        <th scope="col" className="px-4 py-2.5 font-medium">{t('Status')}</th>
                                        <th scope="col" className="px-4 py-2.5 font-medium">{t('Paid')}</th>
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
                                            <td className="max-w-[14rem] truncate px-4 py-3">{order.event}</td>
                                            <td className="px-4 py-3 text-right tabular-nums">{order.tickets}</td>
                                            <td className="px-4 py-3 text-right tabular-nums">{formatMoney(order.total, { locale })}</td>
                                            <td className="px-4 py-3">
                                                <OrderStatusBadge status={order.status} />
                                            </td>
                                            <td className="px-4 py-3 text-muted-foreground">
                                                {order.paid_at && (
                                                    <>
                                                        {formatEventDate(order.paid_at, locale)} {formatTime(order.paid_at, locale)}
                                                        {order.gateway && <span className="block text-xs">{order.gateway}</span>}
                                                    </>
                                                )}
                                            </td>
                                        </tr>
                                    ))}
                                </tbody>
                            </table>
                        </div>
                    </Card>
                )}

                <Pagination page={orders} />
            </div>
        </OrganizerLayout>
    );
}
