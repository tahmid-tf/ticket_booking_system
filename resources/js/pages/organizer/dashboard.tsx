import { Head } from '@inertiajs/react';
import { Banknote, ScanLine, Ticket, TrendingUp } from 'lucide-react';
import type { ReactNode } from 'react';
import { Badge, Card, StatCard } from '@/components/ui/primitives';
import { EVENTS } from '@/data/mock';
import { useTrans } from '@/hooks/use-trans';
import OrganizerLayout from '@/layouts/organizer-layout';
import { formatEventDate } from '@/lib/dates';
import { formatMoney } from '@/lib/money';

const DAILY_SALES = [42, 58, 35, 71, 96, 88, 120, 104, 132, 151, 118, 167, 189, 210];

const ORDERS = [
    { id: 'A7K2Q', buyer: 'Tanvir H.', tickets: '2 × VIP', total: 924000, method: 'bKash', status: 'paid' },
    { id: 'B3M9X', buyer: 'Sadia R.', tickets: '4 × General', total: 616000, method: 'Card', status: 'paid' },
    { id: 'C8P1L', buyer: 'Imran K.', tickets: '1 × General', total: 154000, method: 'Nagad', status: 'paid' },
    { id: 'D2W6Z', buyer: 'Farzana A.', tickets: '2 × General', total: 308000, method: 'bKash', status: 'refunded' },
    { id: 'E5T4N', buyer: 'Rakib U.', tickets: '3 × VIP', total: 1386000, method: 'Card', status: 'paid' },
];

function SalesChart() {
    const { t } = useTrans();
    const max = Math.max(...DAILY_SALES);

    return (
        <div>
            <div className="flex h-44 items-end gap-1.5" role="img" aria-label={t('Tickets sold per day, last 14 days')}>
                {DAILY_SALES.map((value, index) => (
                    <div key={index} className="group relative flex-1">
                        <div className="rounded-t-md bg-primary/80 transition-colors group-hover:bg-primary" style={{ height: `${(value / max) * 176}px` }} />
                        <span className="pointer-events-none absolute -top-7 left-1/2 -translate-x-1/2 rounded bg-foreground px-1.5 py-0.5 text-[11px] text-background opacity-0 group-hover:opacity-100">
                            {value}
                        </span>
                    </div>
                ))}
            </div>
            <div className="mt-2 flex justify-between text-xs text-muted-foreground">
                <span>{t('14 days ago')}</span>
                <span>{t('Today')}</span>
            </div>
        </div>
    );
}

export default function OrganizerDashboard() {
    const { t, locale } = useTrans();
    const event = EVENTS[0];
    const sold = 1588;
    const capacity = 2000;
    const checkedIn = 0;

    return (
        <>
            <Head title={t('Organizer dashboard')} />

            <div className="mx-auto max-w-6xl space-y-6">
                <div className="flex flex-wrap items-center gap-3">
                    <div>
                        <p className="text-sm text-muted-foreground">{t('Showing')}</p>
                        <h2 className="text-xl font-bold">{event.title}</h2>
                    </div>
                    <Badge variant="success" className="ml-auto">
                        {t('On sale')}
                    </Badge>
                    <span className="text-sm text-muted-foreground">{formatEventDate(event.startsAt, locale)}</span>
                </div>

                <div className="grid gap-4 sm:grid-cols-2 lg:grid-cols-4">
                    <StatCard label={t('Sales today')} value={formatMoney(4_850_000, { locale })} delta={{ value: t('+18% vs yesterday'), positive: true }} icon={<TrendingUp />} />
                    <StatCard label={t('Tickets sold')} value={`${sold.toLocaleString()} / ${capacity.toLocaleString()}`} delta={{ value: t(':percent% of capacity', { percent: Math.round((sold / capacity) * 100) }), positive: true }} icon={<Ticket />} />
                    <StatCard label={t('Payout balance')} value={formatMoney(198_430_000, { locale })} delta={{ value: t('Paid 3 days after the event'), positive: true }} icon={<Banknote />} />
                    <StatCard label={t('Checked in')} value={`${checkedIn} / ${sold}`} delta={{ value: t('Gates open on event day'), positive: true }} icon={<ScanLine />} />
                </div>

                <div className="grid gap-6 lg:grid-cols-[1fr_20rem]">
                    <Card className="p-5">
                        <h3 className="font-semibold">{t('Tickets sold')}</h3>
                        <p className="mb-6 text-sm text-muted-foreground">{t('Last 14 days')}</p>
                        <SalesChart />
                    </Card>

                    <Card className="p-5">
                        <h3 className="font-semibold">{t('By ticket type')}</h3>
                        <ul className="mt-4 space-y-4">
                            {[
                                { name: 'General admission', sold: 1188, total: 1600 },
                                { name: 'VIP', sold: 262, total: 300 },
                                { name: 'Student', sold: 138, total: 138 },
                            ].map((row) => (
                                <li key={row.name}>
                                    <div className="flex justify-between text-sm">
                                        <span className="font-medium">{row.name}</span>
                                        <span className="text-muted-foreground tabular-nums">
                                            {row.sold}/{row.total}
                                        </span>
                                    </div>
                                    <div className="mt-1.5 h-2 overflow-hidden rounded-full bg-muted">
                                        <div className="h-full rounded-full bg-primary" style={{ width: `${(row.sold / row.total) * 100}%` }} />
                                    </div>
                                </li>
                            ))}
                        </ul>
                    </Card>
                </div>

                <Card className="overflow-hidden">
                    <div className="p-5 pb-3">
                        <h3 className="font-semibold">{t('Recent orders')}</h3>
                    </div>
                    <div className="overflow-x-auto">
                        <table className="w-full min-w-[36rem] text-sm">
                            <thead className="border-y bg-muted/40 text-left text-muted-foreground">
                                <tr>
                                    <th scope="col" className="px-5 py-2.5 font-medium">{t('Order')}</th>
                                    <th scope="col" className="px-5 py-2.5 font-medium">{t('Buyer')}</th>
                                    <th scope="col" className="px-5 py-2.5 font-medium">{t('Tickets')}</th>
                                    <th scope="col" className="px-5 py-2.5 font-medium">{t('Paid with')}</th>
                                    <th scope="col" className="px-5 py-2.5 text-right font-medium">{t('Total')}</th>
                                    <th scope="col" className="px-5 py-2.5 font-medium">{t('Status')}</th>
                                </tr>
                            </thead>
                            <tbody className="divide-y">
                                {ORDERS.map((order) => (
                                    <tr key={order.id} className="hover:bg-muted/30">
                                        <td className="px-5 py-3 font-mono text-xs">#{order.id}</td>
                                        <td className="px-5 py-3">{order.buyer}</td>
                                        <td className="px-5 py-3">{order.tickets}</td>
                                        <td className="px-5 py-3">{order.method}</td>
                                        <td className="px-5 py-3 text-right tabular-nums">{formatMoney(order.total, { locale })}</td>
                                        <td className="px-5 py-3">
                                            <Badge variant={order.status === 'paid' ? 'success' : 'secondary'}>{t(order.status === 'paid' ? 'Paid' : 'Refunded')}</Badge>
                                        </td>
                                    </tr>
                                ))}
                            </tbody>
                        </table>
                    </div>
                </Card>
            </div>
        </>
    );
}

OrganizerDashboard.layout = (page: ReactNode) => <OrganizerLayout title="Dashboard">{page}</OrganizerLayout>;
