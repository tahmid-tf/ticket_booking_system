import { Head, Link, useForm } from '@inertiajs/react';
import { ArrowLeft, RotateCcw, Trash2 } from 'lucide-react';
import { useState, type FormEvent, type ReactNode } from 'react';
import { DeleteTicketDialog } from '@/components/organizer/delete-ticket-dialog';
import { CustomEntryLabel, MoneyStatusBadge, OrderStatusBadge, TicketStatusBadge } from '@/components/organizer/status-badges';
import { Button } from '@/components/ui/button';
import { Field, Input } from '@/components/ui/input';
import { Dialog, DialogContent } from '@/components/ui/overlay';
import { Badge, Card } from '@/components/ui/primitives';
import { useTrans } from '@/hooks/use-trans';
import OrganizerLayout from '@/layouts/organizer-layout';
import { formatEventDate, formatTime } from '@/lib/dates';
import { formatMoney } from '@/lib/money';

interface Order {
    ulid: string;
    reference: string;
    status: string;
    buyer: { name: string | null; phone: string | null; email: string | null };
    event: { ulid: string; title: string; starts_at: string | null };
    paid_at: string | null;
    gateway: string | null;
    custom_entry: { by: string | null; at: string; remarks: string | null } | null;
    promo_code: string | null;
    fee_mode: 'pass_on' | 'absorb' | null;
    amounts: { subtotal: number; discount: number; platform_fee: number; gateway_fee: number; vat: number; total: number; organizer_net: number; refunded: number; refundable: number };
    items: { name: string | null; quantity: number; unit_price: number; total: number }[];
    tickets: { ulid: string; number: string; type: string | null; seat: string | null; holder: string | null; phone: string | null; status: string; checked_in_at: string | null; deletion: { reason: string; by: string; at: string } | null; deletion_request: { by: string; reason: string } | null }[];
    payments: { gateway: string; method: string | null; reference: string | null; amount: number; status: string; at: string }[];
    refunds: { amount: number; includes_fees: boolean; reason: string; status: string; by: string | null; at: string }[];
}

function Row({ label, children, strong = false }: { label: string; children: ReactNode; strong?: boolean }) {
    return (
        <div className={strong ? 'flex justify-between border-t pt-2 font-semibold' : 'flex justify-between text-sm'}>
            <dt className={strong ? '' : 'text-muted-foreground'}>{label}</dt>
            <dd className="tabular-nums">{children}</dd>
        </div>
    );
}

/**
 * A whole-order refund releases unused tickets. A partial refund returns the entered amount
 * and leaves ticket status unchanged.
 */
function RefundDialog({ order, open, onOpenChange }: { order: Order; open: boolean; onOpenChange: (open: boolean) => void }) {
    const { t, locale } = useTrans();
    const form = useForm<{ type: 'full' | 'partial'; include_fees: boolean; amount: string; reason: string }>({ type: 'full', include_fees: true, amount: '', reason: '' });
    const fees = order.amounts.platform_fee + order.amounts.gateway_fee + order.amounts.vat;

    const submit = (e: FormEvent) => {
        e.preventDefault();
        form.post(route('organizer.orders.refund', order.ulid), {
            preserveScroll: true,
            onSuccess: () => {
                form.reset();
                onOpenChange(false);
            },
        });
    };

    return (
        <Dialog open={open} onOpenChange={onOpenChange}>
            <DialogContent title={t('Refund order #:reference', { reference: order.reference })} description={t('Money goes back to the buyer\'s original payment method. This cannot be undone.')}>
                <form onSubmit={submit} className="grid gap-4">
                    <fieldset className="grid gap-2">
                        <legend className="sr-only">{t('Refund type')}</legend>
                        <label className="flex gap-3 rounded-lg border p-3 has-checked:border-primary">
                            <input type="radio" name="type" className="mt-1 accent-primary" checked={form.data.type === 'full'} onChange={() => form.setData('type', 'full')} />
                            <span>
                                <span className="font-medium">{t('Refund the whole order')}</span>
                                <span className="block text-sm text-muted-foreground">{t('All tickets are cancelled and go back on sale.')}</span>
                            </span>
                        </label>
                        <label className="flex gap-3 rounded-lg border p-3 has-checked:border-primary">
                            <input type="radio" name="type" className="mt-1 accent-primary" checked={form.data.type === 'partial'} onChange={() => form.setData('type', 'partial')} />
                            <span>
                                <span className="font-medium">{t('Refund part of it')}</span>
                                <span className="block text-sm text-muted-foreground">{t('A goodwill amount. Tickets stay valid.')}</span>
                            </span>
                        </label>
                    </fieldset>

                    {form.data.type === 'full' && fees > 0 && (
                        <label className="flex items-start gap-3 text-sm">
                            <input type="checkbox" className="mt-0.5 size-4 shrink-0 accent-primary" checked={form.data.include_fees} onChange={(e) => form.setData('include_fees', e.target.checked)} />
                            <span>
                                {t('Also refund the booking fees (:amount)', { amount: formatMoney(fees, { locale }) })}
                                <span className="block text-muted-foreground">{t('Fees come out of your earnings, not the buyer\'s refund.')}</span>
                            </span>
                        </label>
                    )}

                    {form.data.type === 'partial' && (
                        <Field label={t('Amount in taka')} htmlFor="refund-amount" hint={t('Up to :amount', { amount: formatMoney(order.amounts.refundable, { locale }) })} error={form.errors.amount}>
                            <Input id="refund-amount" inputMode="decimal" required value={form.data.amount} onChange={(e) => form.setData('amount', e.target.value)} />
                        </Field>
                    )}
                    {form.data.type === 'full' && form.errors.amount && <p className="text-sm text-destructive">{form.errors.amount}</p>}

                    <Field label={t('Reason')} htmlFor="refund-reason" hint={t('Kept in the order history.')} error={form.errors.reason}>
                        <Input id="refund-reason" required maxLength={500} value={form.data.reason} onChange={(e) => form.setData('reason', e.target.value)} />
                    </Field>

                    <Button type="submit" variant="destructive" size="lg" disabled={form.processing}>
                        <RotateCcw /> {t('Send refund')}
                    </Button>
                </form>
            </DialogContent>
        </Dialog>
    );
}

type OrderTicket = Order['tickets'][number];

/**
 * Review one order and its tickets. Ticket deletion and payment refunds are separate
 * actions.
 */
export default function OrderShow({ order, canRefund, canDeleteTickets, canRequestDeletion }: { order: Order; canRefund: boolean; canDeleteTickets: boolean; canRequestDeletion: boolean }) {
    const showsTicketActions = canDeleteTickets || canRequestDeletion;
    const { t, locale } = useTrans();
    const [refunding, setRefunding] = useState(false);
    const [deleting, setDeleting] = useState<OrderTicket | null>(null);
    const money = (paisa: number) => formatMoney(paisa, { locale });
    const when = (iso: string) => `${formatEventDate(iso, locale)} ${formatTime(iso, locale)}`;

    return (
        <OrganizerLayout title={t('Orders')}>
            <Head title={t('Order #:reference', { reference: order.reference })} />

            <div className="grid gap-6">
                <div className="flex flex-wrap items-start justify-between gap-4">
                    <div>
                        <Link href={route('organizer.orders.index')} className="inline-flex items-center gap-1 text-sm text-muted-foreground hover:text-foreground">
                            <ArrowLeft className="size-4" aria-hidden /> {t('All orders')}
                        </Link>
                        <h1 className="mt-1 flex items-center gap-3 text-2xl font-bold">
                            <span className="font-mono">#{order.reference}</span> <OrderStatusBadge status={order.status} />
                        </h1>
                        <p className="text-sm text-muted-foreground">
                            {order.event.title}
                            {order.paid_at && ` · ${t('Paid :time', { time: when(order.paid_at) })}`}
                            {order.gateway && !order.custom_entry && ` · ${order.gateway}`}
                        </p>
                        {order.custom_entry && (
                            <div className="mt-2">
                                <CustomEntryLabel by={order.custom_entry.by} />
                            </div>
                        )}
                    </div>
                    {canRefund && order.amounts.refundable > 0 && (
                        <Button variant="outline" onClick={() => setRefunding(true)}>
                            <RotateCcw /> {t('Refund')}
                        </Button>
                    )}
                </div>

                <div className="grid gap-6 lg:grid-cols-[1fr_22rem]">
                    <div className="grid content-start gap-6">
                        {order.custom_entry && (
                            <Card className="p-5">
                                <h2 className="font-semibold">{t('Custom entry')}</h2>
                                <p className="text-sm text-muted-foreground">
                                    {t('Added by :name on :time. No payment was taken through the site.', { name: order.custom_entry.by ?? t('a removed team member'), time: when(order.custom_entry.at) })}
                                </p>
                                <h3 className="mt-3 text-sm font-medium">{t('Remarks')}</h3>
                                <p className="text-sm whitespace-pre-line">{order.custom_entry.remarks ?? <span className="text-muted-foreground">{t('No remarks')}</span>}</p>
                            </Card>
                        )}
                        <Card className="overflow-hidden">
                            <h2 className="p-5 pb-3 font-semibold">{t('Tickets')}</h2>
                            <div className="relative overflow-x-auto">
                                <table className="w-full min-w-[36rem] text-sm">
                                    <thead className="border-y bg-muted/40 text-left text-muted-foreground">
                                        <tr>
                                            <th scope="col" className="px-5 py-2 font-medium">{t('Holder')}</th>
                                            <th scope="col" className="px-5 py-2 font-medium">{t('Ticket')}</th>
                                            <th scope="col" className="px-5 py-2 font-medium">{t('Ticket number')}</th>
                                            <th scope="col" className="px-5 py-2 font-medium">{t('Status')}</th>
                                            {showsTicketActions && (
                                                <th scope="col" className="px-5 py-2">
                                                    <span className="sr-only">{t('Actions')}</span>
                                                </th>
                                            )}
                                        </tr>
                                    </thead>
                                    <tbody className="divide-y">
                                        {order.tickets.map((ticket) => (
                                            <tr key={ticket.ulid}>
                                                <td className="px-5 py-3">
                                                    {ticket.holder ?? '—'}
                                                    {ticket.phone && <span className="block text-xs text-muted-foreground">{ticket.phone}</span>}
                                                </td>
                                                <td className="px-5 py-3">
                                                    {ticket.type}
                                                    {ticket.seat && <span className="block text-xs text-muted-foreground">{t('Seat :seat', { seat: ticket.seat })}</span>}
                                                </td>
                                                <td className="px-5 py-3 font-mono text-xs">{ticket.number}</td>
                                                <td className="px-5 py-3">
                                                    <TicketStatusBadge status={ticket.status} />
                                                    {ticket.checked_in_at && <span className="block text-xs text-muted-foreground">{when(ticket.checked_in_at)}</span>}
                                                    {ticket.deletion && (
                                                        <span className="mt-1 block max-w-[16rem] text-xs text-muted-foreground">
                                                            {t('Deleted by :name, :time', { name: ticket.deletion.by, time: when(ticket.deletion.at) })}
                                                            <span className="block text-foreground">“{ticket.deletion.reason}”</span>
                                                        </span>
                                                    )}
                                                    {ticket.deletion_request && (
                                                        <span className="mt-1 block max-w-[16rem] text-xs text-muted-foreground">
                                                            <Badge variant="warning">{t('Deletion requested')}</Badge>
                                                            <span className="mt-1 block">{t('by :name', { name: ticket.deletion_request.by })}</span>
                                                            <span className="block text-foreground">“{ticket.deletion_request.reason}”</span>
                                                        </span>
                                                    )}
                                                </td>
                                                {showsTicketActions && (
                                                    <td className="px-5 py-3 text-right">
                                                        {ticket.status === 'valid' && !ticket.checked_in_at && (canDeleteTickets || !ticket.deletion_request) && (
                                                            <Button
                                                                variant="ghost"
                                                                size="sm"
                                                                className="text-destructive hover:text-destructive"
                                                                onClick={() => setDeleting(ticket)}
                                                                aria-label={canDeleteTickets ? t('Delete ticket :number', { number: ticket.number }) : t('Ask to delete ticket :number', { number: ticket.number })}
                                                            >
                                                                <Trash2 /> {canDeleteTickets ? t('Delete') : t('Request deletion')}
                                                            </Button>
                                                        )}
                                                    </td>
                                                )}
                                            </tr>
                                        ))}
                                    </tbody>
                                </table>
                            </div>
                        </Card>

                        {order.refunds.length > 0 && (
                            <Card className="p-5">
                                <h2 className="mb-3 font-semibold">{t('Refunds')}</h2>
                                <ul className="divide-y text-sm">
                                    {order.refunds.map((refund, index) => (
                                        <li key={index} className="flex flex-wrap items-center gap-3 py-2">
                                            <span className="font-medium tabular-nums">{money(refund.amount)}</span>
                                            <MoneyStatusBadge status={refund.status} />
                                            <span className="min-w-0 flex-1 truncate text-muted-foreground">{refund.reason}</span>
                                            <span className="text-muted-foreground">
                                                {refund.by && `${refund.by} · `}
                                                {when(refund.at)}
                                            </span>
                                        </li>
                                    ))}
                                </ul>
                            </Card>
                        )}

                        <Card className="p-5">
                            <h2 className="mb-3 font-semibold">{t('Payments')}</h2>
                            <ul className="divide-y text-sm">
                                {order.payments.map((payment, index) => (
                                    <li key={index} className="flex flex-wrap items-center gap-3 py-2">
                                        <span className="font-medium">{payment.gateway}</span>
                                        <span className="tabular-nums">{money(payment.amount)}</span>
                                        <MoneyStatusBadge status={payment.status} />
                                        <span className="min-w-0 flex-1 truncate font-mono text-xs text-muted-foreground">{payment.reference}</span>
                                        <span className="text-muted-foreground">{when(payment.at)}</span>
                                    </li>
                                ))}
                            </ul>
                        </Card>
                    </div>

                    <div className="grid content-start gap-6">
                        <Card className="p-5">
                            <h2 className="mb-3 font-semibold">{t('Buyer')}</h2>
                            <p className="font-medium">{order.buyer.name ?? '—'}</p>
                            {order.buyer.phone && <p className="text-sm text-muted-foreground">{order.buyer.phone}</p>}
                            {order.buyer.email && <p className="text-sm text-muted-foreground">{order.buyer.email}</p>}
                        </Card>

                        <Card className="p-5">
                            <h2 className="mb-3 font-semibold">{t('Amounts')}</h2>
                            <dl className="grid gap-1.5">
                                {order.items.map((item, index) => (
                                    <Row key={index} label={`${item.quantity} × ${item.name ?? t('Ticket')}`}>
                                        {money(item.total)}
                                    </Row>
                                ))}
                                {order.amounts.discount > 0 && <Row label={order.promo_code ? t('Promo :code', { code: order.promo_code }) : t('Discount')}>−{money(order.amounts.discount)}</Row>}
                                <Row label={order.fee_mode === 'absorb' ? t('Platform fee (you pay)') : t('Service Charge (buyer pays)')}>{money(order.amounts.platform_fee)}</Row>
                                <Row label={order.fee_mode === 'absorb' ? t('Payment processing (you pay)') : t('Payment processing (buyer pays)')}>{money(order.amounts.gateway_fee)}</Row>
                                {order.amounts.vat > 0 && <Row label={t('VAT on fees')}>{money(order.amounts.vat)}</Row>}
                                <Row label={t('Buyer paid')} strong>
                                    {money(order.amounts.total)}
                                </Row>
                                {order.amounts.refunded > 0 && <Row label={t('Refunded')}>−{money(order.amounts.refunded)}</Row>}
                                <Row label={t('Your earnings from this order')} strong>
                                    {money(order.amounts.organizer_net)}
                                </Row>
                            </dl>
                        </Card>
                    </div>
                </div>
            </div>

            {canRefund && <RefundDialog order={order} open={refunding} onOpenChange={setRefunding} />}
            {showsTicketActions && deleting && (
                <DeleteTicketDialog
                    orderUlid={order.ulid}
                    tickets={[{ ulid: deleting.ulid, number: deleting.number, holder: deleting.holder, type: deleting.type }]}
                    open
                    asRequest={!canDeleteTickets}
                    onClose={() => setDeleting(null)}
                />
            )}
        </OrganizerLayout>
    );
}
