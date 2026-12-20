import { Head, Link, usePage } from '@inertiajs/react';
import { Banknote, CalendarDays, Plus, ScanLine, Ticket, TrendingUp, UserPlus } from 'lucide-react';
import type { ReactNode } from 'react';
import { BarChart } from '@/components/organizer/bar-chart';
import { CustomEntryLabel, OrderStatusBadge } from '@/components/organizer/status-badges';
import { buttonVariants } from '@/components/ui/button';
import { Card, EmptyState, StatCard } from '@/components/ui/primitives';
import { useTrans } from '@/hooks/use-trans';
import OrganizerLayout from '@/layouts/organizer-layout';
import { formatEventDate, formatTime } from '@/lib/dates';
import { formatMoney } from '@/lib/money';
import type { SharedProps } from '@/types';

interface Props {
    kpis: {
        sales_today: number;
        sales_yesterday: number;
        tickets_today: number;
        revenue_30_days: number;
        upcoming_sold: number;
        upcoming_capacity: number;
        available_payout: number;
        checked_in_today: number;
    };
    daily: { date: string; total: number; tickets: number }[];
    ticketTypes: { name: string; event: string; sold: number; total: number }[];
    upcoming: { ulid: string; title: string; status: string; starts_at: string; sold: number; capacity: number }[];
    canAddCustomEntries: boolean;
    recentOrders: { ulid: string; reference: string; buyer: string | null; event: string; tickets: number; total: number; gateway: string | null; custom_entry: boolean; entered_by: string | null; status: string; paid_at: string }[];
}

function shortDate(date: string, locale: 'en' | 'bn'): string {
    return new Intl.DateTimeFormat(locale === 'bn' ? 'bn-BD' : 'en-GB', { day: 'numeric', month: 'short', timeZone: 'UTC' }).format(new Date(`${date}T00:00:00Z`));
}

/**
 * Summarize sales and upcoming events for the current organization.
 */
export default function OrganizerDashboard({ kpis, daily, ticketTypes, upcoming, recentOrders, canAddCustomEntries }: Props) {
    const { t, locale } = useTrans();
    const showPayouts = usePage<SharedProps>().props.organization?.features.payouts;
    const change = kpis.sales_yesterday > 0 ? Math.round(((kpis.sales_today - kpis.sales_yesterday) / kpis.sales_yesterday) * 100) : null;
    const thirtyDayTickets = daily.reduce((sum, day) => sum + day.tickets, 0);

    return (
        <>
            <Head title={t('Organizer dashboard')} />

            <div className="mx-auto max-w-6xl space-y-6">
                <div className="grid grid-cols-2 gap-3 sm:gap-4 lg:grid-cols-4">
                    <StatCard
                        label={t('Sales today')}
                        value={formatMoney(kpis.sales_today, { locale })}
                        delta={change === null ? { value: t(':count tickets', { count: kpis.tickets_today }), positive: true } : { value: t(':percent% vs yesterday', { percent: change > 0 ? `+${change}` : change }), positive: change >= 0 }}
                        icon={<TrendingUp />}
                    />
                    <StatCard
                        label={t('Upcoming events sold')}
                        value={`${kpis.upcoming_sold.toLocaleString()} / ${kpis.upcoming_capacity.toLocaleString()}`}
                        delta={{ value: t(':percent% of capacity', { percent: kpis.upcoming_capacity ? Math.round((kpis.upcoming_sold / kpis.upcoming_capacity) * 100) : 0 }), positive: true }}
                        icon={<Ticket />}
                    />
                    {showPayouts ? (
                        <StatCard label={t('Available to pay out')} value={formatMoney(kpis.available_payout, { locale })} delta={{ value: t('Your earnings, 30 days: :amount', { amount: formatMoney(kpis.revenue_30_days, { locale }) }), positive: true }} icon={<Banknote />} />
                    ) : (
                        <StatCard label={t('Your earnings, 30 days')} value={formatMoney(kpis.revenue_30_days, { locale })} icon={<Banknote />} />
                    )}
                    <StatCard label={t('Checked in today')} value={kpis.checked_in_today.toLocaleString()} icon={<ScanLine />} />
                </div>

                <div className="grid gap-6 lg:grid-cols-[1fr_20rem]">
                    <Card className="p-6">
                        <h2 className="font-semibold">{t('Sales')}</h2>
                        <p className="mb-6 text-sm text-muted-foreground">{t('Last 30 days · :count tickets', { count: thirtyDayTickets.toLocaleString() })}</p>
                        <BarChart
                            caption={t('Sales per day, last 30 days')}
                            labelEvery={7}
                            bars={daily.map((day) => ({
                                key: day.date,
                                value: day.total,
                                label: shortDate(day.date, locale),
                                title: `${shortDate(day.date, locale)}: ${formatMoney(day.total, { locale })} · ${t(':count tickets', { count: day.tickets })}`,
                            }))}
                        />
                    </Card>

                    <Card className="p-6">
                        <h2 className="font-semibold">{t('By ticket type')}</h2>
                        <p className="text-sm text-muted-foreground">{t('Upcoming events')}</p>
                        {ticketTypes.length === 0 ? (
                            <p className="mt-6 text-sm text-muted-foreground">{t('No tickets on sale yet.')}</p>
                        ) : (
                            <ul className="mt-4 space-y-4">
                                {ticketTypes.map((row) => (
                                    <li key={`${row.event}-${row.name}`}>
                                        <div className="flex justify-between gap-2 text-sm">
                                            <span className="truncate font-medium" title={row.event}>
                                                {row.name}
                                            </span>
                                            <span className="text-muted-foreground tabular-nums">
                                                {row.sold}/{row.total}
                                            </span>
                                        </div>
                                        <p className="truncate text-xs text-muted-foreground">{row.event}</p>
                                        <div className="mt-1.5 h-2 overflow-hidden rounded-full bg-muted">
                                            <div className="h-full rounded-full bg-primary" style={{ width: `${row.total ? (row.sold / row.total) * 100 : 0}%` }} />
                                        </div>
                                    </li>
                                ))}
                            </ul>
                        )}
                    </Card>
                </div>

                <Card className="p-6">
                    <div className="flex flex-wrap items-center justify-between gap-3">
                        <h2 className="font-semibold">{t('Upcoming events')}</h2>
                        <div className="flex flex-wrap gap-2">
                            {canAddCustomEntries && (
                                <Link href={route('organizer.orders.custom')} className={buttonVariants({ size: 'sm', variant: 'outline' })}>
                                    <UserPlus /> {t('Add custom entry')}
                                </Link>
                            )}
                            <Link href={route('organizer.events.create')} className={buttonVariants({ size: 'sm' })}>
                                <Plus /> {t('Create event')}
                            </Link>
                        </div>
                    </div>
                    {upcoming.length === 0 ? (
                        <div className="mt-5">
                            <EmptyState icon={<CalendarDays />} title={t('No upcoming events')} body={t('Create an event and start selling in minutes.')} />
                        </div>
                    ) : (
                        <ul className="mt-5 divide-y">
                            {upcoming.map((event) => (
                                <li key={event.ulid} className="flex flex-wrap items-center gap-4 py-3">
                                    <div className="min-w-0 flex-1">
                                        <Link href={route('organizer.events.edit', [event.ulid, 'basics'])} className="font-medium hover:underline">
                                            {event.title}
                                        </Link>
                                        <p className="text-sm text-muted-foreground">
                                            {formatEventDate(event.starts_at, locale)} · {formatTime(event.starts_at, locale)}
                                            {event.status === 'in_review' && ` · ${t('In review')}`}
                                        </p>
                                    </div>
                                    <div className="w-40">
                                        <p className="text-right text-sm tabular-nums">
                                            {event.sold.toLocaleString()} / {event.capacity.toLocaleString()}
                                        </p>
                                        <div className="mt-1 h-1.5 overflow-hidden rounded-full bg-muted">
                                            <div className="h-full bg-primary" style={{ width: `${event.capacity ? (event.sold / event.capacity) * 100 : 0}%` }} />
                                        </div>
                                    </div>
                                </li>
                            ))}
                        </ul>
                    )}
                </Card>

                <Card className="overflow-hidden">
                    <div className="flex items-center justify-between p-5 pb-3">
                        <h2 className="font-semibold">{t('Recent orders')}</h2>
                        <Link href={route('organizer.orders.index')} className="text-sm font-medium text-primary hover:underline">
                            {t('All orders')}
                        </Link>
                    </div>
                    {recentOrders.length === 0 ? (
                        <p className="px-5 pb-5 text-sm text-muted-foreground">{t('Orders appear here as soon as someone buys.')}</p>
                    ) : (
                        <div className="relative overflow-x-auto">
                            <table className="w-full min-w-[40rem] text-sm">
                                <thead className="border-y bg-muted/40 text-left text-muted-foreground">
                                    <tr>
                                        <th scope="col" className="px-5 py-2.5 font-medium">{t('Order')}</th>
                                        <th scope="col" className="px-5 py-2.5 font-medium">{t('Buyer')}</th>
                                        <th scope="col" className="px-5 py-2.5 font-medium">{t('Event')}</th>
                                        <th scope="col" className="px-5 py-2.5 font-medium">{t('Paid with')}</th>
                                        <th scope="col" className="px-5 py-2.5 text-right font-medium">{t('Total')}</th>
                                        <th scope="col" className="px-5 py-2.5 font-medium">{t('Status')}</th>
                                    </tr>
                                </thead>
                                <tbody className="divide-y">
                                    {recentOrders.map((order) => (
                                        <tr key={order.ulid} className="hover:bg-muted/30">
                                            <td className="px-5 py-3">
                                                <Link href={route('organizer.orders.show', order.ulid)} className="font-mono text-xs hover:underline">
                                                    #{order.reference}
                                                </Link>
                                            </td>
                                            <td className="px-5 py-3">
                                                {order.buyer ?? '—'}
                                                <span className="block text-xs text-muted-foreground">{t(':count tickets', { count: order.tickets })}</span>
                                            </td>
                                            <td className="max-w-[14rem] truncate px-5 py-3">{order.event}</td>
                                            <td className="px-5 py-3">{order.custom_entry ? <CustomEntryLabel by={order.entered_by} /> : (order.gateway ?? '—')}</td>
                                            <td className="px-5 py-3 text-right tabular-nums">{formatMoney(order.total, { locale })}</td>
                                            <td className="px-5 py-3">
                                                <OrderStatusBadge status={order.status} />
                                            </td>
                                        </tr>
                                    ))}
                                </tbody>
                            </table>
                        </div>
                    )}
                </Card>
            </div>
        </>
    );
}

OrganizerDashboard.layout = (page: ReactNode) => <OrganizerLayout title="Dashboard">{page}</OrganizerLayout>;
