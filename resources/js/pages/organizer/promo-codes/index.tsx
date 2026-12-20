import { Head, Link, router } from '@inertiajs/react';
import { ArrowLeft, Tag } from 'lucide-react';
import { Toggle } from '@/components/ui/controls';
import { Card, EmptyState } from '@/components/ui/primitives';
import { useTrans } from '@/hooks/use-trans';
import OrganizerLayout from '@/layouts/organizer-layout';
import { formatEventDate } from '@/lib/dates';
import { formatMoney } from '@/lib/money';

interface Code {
    id: number;
    code: string;
    event: { ulid: string; title: string };
    discount_type: 'percent' | 'fixed';
    discount_value: number;
    uses: number;
    max_uses: number | null;
    orders: number;
    discount_total: number;
    revenue: number;
    is_active: boolean;
    ends_at: string | null;
}

/**
 * Show how often each promo code was used. Organizers create codes in the event editor.
 */
export default function PromoCodesIndex({ codes, canManage }: { codes: Code[]; canManage: boolean }) {
    const { t, locale } = useTrans();
    const money = (paisa: number) => formatMoney(paisa, { locale });

    return (
        <OrganizerLayout title={t('Orders')}>
            <Head title={t('Promo codes')} />

            <div className="grid gap-4">
                <div>
                    <Link href={route('organizer.orders.index')} className="inline-flex items-center gap-1 text-sm text-muted-foreground hover:text-foreground">
                        <ArrowLeft className="size-4" aria-hidden /> {t('Orders')}
                    </Link>
                    <h1 className="mt-1 text-2xl font-bold">{t('Promo codes')}</h1>
                    <p className="text-sm text-muted-foreground">{t('Create and edit codes in each event\'s Tickets step.')}</p>
                </div>

                {codes.length === 0 ? (
                    <EmptyState icon={<Tag />} title={t('No promo codes yet')} body={t('Add codes in the Tickets step of an event.')} />
                ) : (
                    <Card className="overflow-hidden">
                        <div className="relative overflow-x-auto">
                            <table className="w-full min-w-[48rem] text-sm">
                                <thead className="border-b bg-muted/40 text-left text-muted-foreground">
                                    <tr>
                                        <th scope="col" className="px-4 py-2.5 font-medium">{t('Code')}</th>
                                        <th scope="col" className="px-4 py-2.5 font-medium">{t('Event')}</th>
                                        <th scope="col" className="px-4 py-2.5 font-medium">{t('Discount')}</th>
                                        <th scope="col" className="px-4 py-2.5 text-right font-medium">{t('Used')}</th>
                                        <th scope="col" className="px-4 py-2.5 text-right font-medium">{t('Discount given')}</th>
                                        <th scope="col" className="px-4 py-2.5 text-right font-medium">{t('Ticket revenue')}</th>
                                        <th scope="col" className="px-4 py-2.5 font-medium">{t('Active')}</th>
                                    </tr>
                                </thead>
                                <tbody className="divide-y">
                                    {codes.map((code) => (
                                        <tr key={code.id}>
                                            <td className="px-4 py-3 font-mono font-semibold">{code.code}</td>
                                            <td className="max-w-[14rem] px-4 py-3">
                                                <Link href={route('organizer.events.edit', [code.event.ulid, 'tickets'])} className="block truncate hover:underline">
                                                    {code.event.title}
                                                </Link>
                                                {code.ends_at && <span className="text-xs text-muted-foreground">{t('Ends :date', { date: formatEventDate(code.ends_at, locale) })}</span>}
                                            </td>
                                            <td className="px-4 py-3">{code.discount_type === 'percent' ? `${code.discount_value / 100}%` : money(code.discount_value)}</td>
                                            <td className="px-4 py-3 text-right tabular-nums">
                                                {code.uses}
                                                {code.max_uses !== null && <span className="text-muted-foreground"> / {code.max_uses}</span>}
                                            </td>
                                            <td className="px-4 py-3 text-right tabular-nums">{money(code.discount_total)}</td>
                                            <td className="px-4 py-3 text-right tabular-nums">{money(code.revenue)}</td>
                                            <td className="px-4 py-3">
                                                {canManage ? (
                                                    <Toggle checked={code.is_active} label={t('Promo code :code active', { code: code.code })} onChange={() => router.post(route('organizer.promo-codes.toggle', code.id), {}, { preserveScroll: true })} />
                                                ) : code.is_active ? (
                                                    t('Yes')
                                                ) : (
                                                    t('No')
                                                )}
                                            </td>
                                        </tr>
                                    ))}
                                </tbody>
                            </table>
                        </div>
                    </Card>
                )}
            </div>
        </OrganizerLayout>
    );
}
