import { Head, Link, useForm } from '@inertiajs/react';
import { ArrowLeft, CreditCard, Download, Smartphone } from 'lucide-react';
import type { FormEvent, ReactNode } from 'react';
import { Button } from '@/components/ui/button';
import { Badge, Card, Separator } from '@/components/ui/primitives';
import { useTrans } from '@/hooks/use-trans';
import OrganizerLayout from '@/layouts/organizer-layout';
import { formatLongDate } from '@/lib/dates';
import { formatMoney } from '@/lib/money';
import { cn } from '@/lib/utils';

interface InvoiceProps {
    invoice: {
        ulid: string;
        number: string;
        description: string;
        status: 'open' | 'paid' | 'void';
        due_at: string | null;
        paid_at: string | null;
        payable: boolean;
        plan_price: number;
        credit: number;
        subtotal: number;
        vat: number;
        total: number;
    };
    gateways: { value: string; label: string }[];
    sandbox: boolean;
}

/**
 * Show the charges on a subscription invoice and let the organizer pay an open invoice.
 */
export default function BillingInvoice({ invoice, gateways, sandbox }: InvoiceProps) {
    const { t, locale } = useTrans();
    const money = (paisa: number) => formatMoney(paisa, { locale });
    const form = useForm({ gateway: gateways[0]?.value ?? '' });

    const submit = (event: FormEvent) => {
        event.preventDefault();
        form.post(route('organizer.billing.invoices.checkout', invoice.ulid));
    };

    return (
        <>
            <Head title={t('Invoice :number', { number: invoice.number })} />
            <div className="grid max-w-xl gap-6">
                <Link href={route('organizer.billing')} className="inline-flex items-center gap-1 text-sm font-medium text-muted-foreground hover:text-foreground">
                    <ArrowLeft className="size-4" aria-hidden /> {t('Billing')}
                </Link>

                <Card className="p-6">
                    <div className="flex items-start justify-between gap-4">
                        <div>
                            <p className="text-sm text-muted-foreground">{invoice.number}</p>
                            <h1 className="mt-1 text-xl font-bold">{invoice.description}</h1>
                        </div>
                        {invoice.status === 'paid' ? <Badge variant="success">{t('Paid')}</Badge> : invoice.status === 'void' ? <Badge variant="outline">{t('Cancelled')}</Badge> : <Badge variant="warning">{t('Unpaid')}</Badge>}
                    </div>

                    <dl className="mt-6 space-y-2 text-sm">
                        <div className="flex justify-between">
                            <dt className="text-muted-foreground">{t('Plan price')}</dt>
                            <dd className="tabular-nums">{money(invoice.plan_price)}</dd>
                        </div>
                        {invoice.credit > 0 && (
                            <div className="flex justify-between">
                                <dt className="text-muted-foreground">{t('Credit for unused time')}</dt>
                                <dd className="tabular-nums">−{money(invoice.credit)}</dd>
                            </div>
                        )}
                        {invoice.vat > 0 && (
                            <div className="flex justify-between">
                                <dt className="text-muted-foreground">{t('VAT')}</dt>
                                <dd className="tabular-nums">{money(invoice.vat)}</dd>
                            </div>
                        )}
                        <Separator className="my-3" />
                        <div className="flex justify-between text-base font-bold">
                            <dt>{t('Total')}</dt>
                            <dd className="tabular-nums">{money(invoice.total)}</dd>
                        </div>
                    </dl>

                    {invoice.paid_at && <p className="mt-4 text-sm text-muted-foreground">{t('Paid on :date', { date: formatLongDate(invoice.paid_at, locale) })}</p>}

                    <a href={route('organizer.billing.invoices.download', invoice.ulid)} className="mt-4 inline-flex items-center gap-1.5 text-sm font-semibold text-primary hover:underline">
                        <Download className="size-4" aria-hidden /> {t('Download PDF')}
                    </a>
                </Card>

                {invoice.payable && (
                    <Card className="p-6">
                        <form onSubmit={submit}>
                            <fieldset>
                                <legend className="text-lg font-semibold">{t('Choose how you pay')}</legend>
                                <div className="mt-4 grid gap-3 sm:grid-cols-2">
                                    {gateways.map((gateway) => (
                                        <label
                                            key={gateway.value}
                                            className={cn(
                                                'flex cursor-pointer items-center gap-3 rounded-xl border p-4 has-[:focus-visible]:ring-2 has-[:focus-visible]:ring-ring',
                                                form.data.gateway === gateway.value ? 'border-primary bg-accent/50 ring-1 ring-primary' : 'hover:border-foreground/30',
                                            )}
                                        >
                                            <input type="radio" name="gateway" value={gateway.value} checked={form.data.gateway === gateway.value} onChange={() => form.setData('gateway', gateway.value)} className="sr-only" />
                                            {gateway.value === 'bkash' ? <Smartphone className="size-5" aria-hidden /> : <CreditCard className="size-5" aria-hidden />}
                                            <span className="font-medium">{gateway.label}</span>
                                        </label>
                                    ))}
                                </div>
                                {form.errors.gateway && <p className="mt-2 text-sm text-destructive">{form.errors.gateway}</p>}
                            </fieldset>
                            <Button type="submit" className="mt-5 w-full" disabled={form.processing || !form.data.gateway}>
                                {t('Pay :amount', { amount: money(invoice.total) })}
                            </Button>
                            {sandbox && <p className="mt-3 text-center text-xs text-muted-foreground">{t('Test mode: no real money is charged.')}</p>}
                        </form>
                    </Card>
                )}
            </div>
        </>
    );
}

BillingInvoice.layout = (page: ReactNode) => <OrganizerLayout title="Billing">{page}</OrganizerLayout>;
