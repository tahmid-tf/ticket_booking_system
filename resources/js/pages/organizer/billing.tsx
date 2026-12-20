import { Head, Link, router } from '@inertiajs/react';
import { CalendarClock, Download, FileText } from 'lucide-react';
import { useState, type ReactNode } from 'react';
import { Button } from '@/components/ui/button';
import { Badge, Card, EmptyState } from '@/components/ui/primitives';
import { useConfirm } from '@/hooks/use-confirm';
import { useTrans } from '@/hooks/use-trans';
import OrganizerLayout from '@/layouts/organizer-layout';
import { formatLongDate } from '@/lib/dates';
import { planRate } from '@/lib/fees';
import { formatMoney } from '@/lib/money';
import { cn } from '@/lib/utils';

type Outcome = 'current' | 'activated' | 'scheduled' | 'awaiting_payment';

interface BillingPlan {
    slug: string;
    name: string;
    description: string | null;
    monthly_price: number;
    commission_bps: number;
    per_ticket_fixed: number;
    outcome: Outcome;
    amount_due: number;
    credit: number;
    effective_at: string | null;
}

interface InvoiceSummary {
    ulid: string;
    number: string;
    description: string;
    total: number;
    status: 'open' | 'paid';
    due_at: string | null;
    paid_at: string | null;
    payable: boolean;
}

interface BillingProps {
    current: {
        plan: { slug: string; name: string } | null;
        status: 'active' | 'past_due' | null;
        period_end: string | null;
        scheduled_plan: { slug: string; name: string } | null;
    };
    plans: BillingPlan[];
    invoices: InvoiceSummary[];
    vatPercent: number;
}

/**
 * Compare plans and preview how a change affects the current subscription and the next bill.
 */
export default function Billing({ current, plans, invoices, vatPercent }: BillingProps) {
    const { t, locale } = useTrans();
    const money = (paisa: number) => formatMoney(paisa, { locale });
    const date = (iso: string) => formatLongDate(iso, locale);
    const [pending, setPending] = useState<string | null>(null);
    const openInvoice = invoices.find((invoice) => invoice.payable);

    const { confirm, confirmation } = useConfirm();

    /**
     * Confirm the effective date for a scheduled switch. Other choices go straight to the
     * server, which decides whether an invoice is needed.
     */
    const choose = (plan: BillingPlan) => {
        if (plan.outcome === 'scheduled') {
            confirm({
                title: t('Switch to :plan on :date?', { plan: t(plan.name), date: plan.effective_at ? date(plan.effective_at) : '' }),
                description: t('You keep your current plan until then.'),
                action: t('Yes, switch plan'),
                visit: (options) => router.post(route('organizer.billing.plan'), { plan: plan.slug }, options),
            });

            return;
        }

        router.post(route('organizer.billing.plan'), { plan: plan.slug }, { preserveScroll: true, onStart: () => setPending(plan.slug), onFinish: () => setPending(null) });
    };

    const actionLabel = (plan: BillingPlan) =>
        ({
            current: t('Current plan'),
            activated: t('Switch to :plan', { plan: t(plan.name) }),
            scheduled: t('Switch at period end'),
            awaiting_payment: t('Upgrade · pay :amount', { amount: money(plan.amount_due) }),
        })[plan.outcome];

    return (
        <>
            <Head title={t('Billing')} />
            <div className="grid max-w-5xl gap-6">
                <Card className="p-6">
                    <div className="flex flex-wrap items-start justify-between gap-4">
                        <div>
                            <p className="text-sm text-muted-foreground">{t('Your plan')}</p>
                            <p className="mt-1 flex items-center gap-2 text-2xl font-bold">
                                {current.plan ? t(current.plan.name) : t('Starter')}
                                {current.status === 'past_due' && <Badge variant="destructive">{t('Payment overdue')}</Badge>}
                            </p>
                            {current.period_end && <p className="mt-1 text-sm text-muted-foreground">{t('Renews on :date', { date: date(current.period_end) })}</p>}
                            {current.status === 'past_due' && <p className="mt-2 text-sm text-destructive">{t('Starter rates apply to new sales until the overdue invoice is paid.')}</p>}
                        </div>
                        {openInvoice && (
                            <Link href={route('organizer.billing.invoices.show', openInvoice.ulid)}>
                                <Button>{t('Pay :amount', { amount: money(openInvoice.total) })}</Button>
                            </Link>
                        )}
                    </div>

                    {current.scheduled_plan && current.period_end && (
                        <div className="mt-5 flex flex-wrap items-center justify-between gap-3 rounded-xl bg-accent p-4 text-sm text-accent-foreground">
                            <p className="flex items-center gap-2">
                                <CalendarClock className="size-4" aria-hidden />
                                {t('Switching to :plan on :date.', { plan: t(current.scheduled_plan.name), date: date(current.period_end) })}
                            </p>
                            <Button variant="outline" size="sm" onClick={() => router.delete(route('organizer.billing.scheduled.destroy'), { preserveScroll: true })}>
                                {t('Keep my current plan')}
                            </Button>
                        </div>
                    )}
                </Card>

                <section aria-labelledby="plans-heading">
                    <div className="flex items-baseline justify-between gap-4">
                        <h2 id="plans-heading" className="text-lg font-semibold">
                            {t('Change plan')}
                        </h2>
                        <Link href={route('pricing')} className="text-sm font-semibold text-primary hover:underline">
                            {t('Compare plans with the fee calculator')}
                        </Link>
                    </div>
                    <div className="mt-3 grid gap-4 md:grid-cols-3">
                        {plans.map((plan) => (
                            <Card key={plan.slug} className={cn('flex flex-col p-5', plan.outcome === 'current' && 'border-primary ring-1 ring-primary')}>
                                <h3 className="font-semibold">{t(plan.name)}</h3>
                                <p className="mt-2">
                                    <span className="text-2xl font-bold tabular-nums">{plan.monthly_price === 0 ? t('Free') : money(plan.monthly_price)}</span>
                                    {plan.monthly_price > 0 && <span className="text-sm text-muted-foreground"> / {t('month')}</span>}
                                </p>
                                <p className="mt-1 text-sm text-muted-foreground">{planRate(t, plan, money)}</p>
                                {plan.outcome === 'awaiting_payment' && plan.credit > 0 && (
                                    <p className="mt-3 text-xs text-muted-foreground">{t('Includes :amount credit for unused time on your current plan.', { amount: money(plan.credit) })}</p>
                                )}
                                {plan.outcome === 'scheduled' && plan.effective_at && (
                                    <p className="mt-3 text-xs text-muted-foreground">{t('Starts on :date, when your current period ends.', { date: date(plan.effective_at) })}</p>
                                )}
                                <Button
                                    className="mt-5 w-full"
                                    variant={plan.outcome === 'awaiting_payment' ? 'default' : 'outline'}
                                    disabled={plan.outcome === 'current' || pending !== null || current.scheduled_plan?.slug === plan.slug}
                                    onClick={() => choose(plan)}
                                >
                                    {current.scheduled_plan?.slug === plan.slug ? t('Scheduled') : actionLabel(plan)}
                                </Button>
                            </Card>
                        ))}
                    </div>
                    <p className="mt-3 text-xs text-muted-foreground">
                        {vatPercent > 0
                            ? t('Prices exclude :rate% VAT. Upgrades start when paid; downgrades start at the end of the period you have paid for.', { rate: vatPercent })
                            : t('Upgrades start when paid; downgrades start at the end of the period you have paid for.')}
                    </p>
                </section>

                <section aria-labelledby="invoices-heading">
                    <h2 id="invoices-heading" className="text-lg font-semibold">
                        {t('Invoices')}
                    </h2>
                    {invoices.length === 0 ? (
                        <Card className="mt-3">
                            <EmptyState icon={<FileText />} title={t('No invoices yet')} body={t('Invoices for paid plans appear here.')} />
                        </Card>
                    ) : (
                        <Card className="mt-3 divide-y">
                            {invoices.map((invoice) => (
                                <div key={invoice.ulid} className="flex flex-wrap items-center gap-x-4 gap-y-2 p-4">
                                    <div className="min-w-0 flex-1">
                                        <p className="font-medium">{invoice.number}</p>
                                        <p className="truncate text-sm text-muted-foreground">{invoice.description}</p>
                                    </div>
                                    <span className="font-semibold tabular-nums">{money(invoice.total)}</span>
                                    {invoice.status === 'paid' ? (
                                        <Badge variant="success">{t('Paid :date', { date: invoice.paid_at ? date(invoice.paid_at) : '' })}</Badge>
                                    ) : (
                                        <Link href={route('organizer.billing.invoices.show', invoice.ulid)}>
                                            <Badge variant="warning">{t('Due :date', { date: invoice.due_at ? date(invoice.due_at) : '' })}</Badge>
                                        </Link>
                                    )}
                                    <a href={route('organizer.billing.invoices.download', invoice.ulid)} className="inline-flex size-9 items-center justify-center rounded-lg hover:bg-muted" aria-label={t('Download :number', { number: invoice.number })}>
                                        <Download className="size-4" />
                                    </a>
                                </div>
                            ))}
                        </Card>
                    )}
                </section>
            </div>
            {confirmation}
        </>
    );
}

Billing.layout = (page: ReactNode) => <OrganizerLayout title="Billing">{page}</OrganizerLayout>;
