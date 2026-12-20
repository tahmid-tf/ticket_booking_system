import { Head, Link, useHttp } from '@inertiajs/react';
import { Check, Loader2, Plus, Sparkles, Trash2 } from 'lucide-react';
import { useEffect, useRef, useState, type ReactNode } from 'react';
import { Button } from '@/components/ui/button';
import { Toggle } from '@/components/ui/controls';
import { Input, Label } from '@/components/ui/input';
import { Badge, Card, Separator } from '@/components/ui/primitives';
import { useTrans } from '@/hooks/use-trans';
import PublicLayout from '@/layouts/public-layout';
import { formatBps, planHighlights, planRate, type FeeInput, type FeeMode, type FeeResult, type PricingAddon, type PricingPlan, type TicketLine } from '@/lib/fees';
import { formatMoney } from '@/lib/money';
import { cn } from '@/lib/utils';

interface PricingProps {
    plans: PricingPlan[];
    addons: PricingAddon[];
    defaults: FeeInput;
    initial: FeeResult | null;
}

function Row({ label, value, strong, negative, hint, details }: { label: string; value: string; strong?: boolean; negative?: boolean; hint?: string; details?: { label: string; working: string }[] }) {
    return (
        <div>
            <div className={cn('flex justify-between gap-4 text-sm', strong && 'text-base font-bold')}>
                <dt className={cn(!strong && 'text-muted-foreground')}>{label}</dt>
                <dd className={cn('tabular-nums', negative && 'text-muted-foreground')}>
                    {negative && '−'}
                    {value}
                </dd>
            </div>
            {hint && <p className="mt-0.5 text-xs text-muted-foreground/80">{hint}</p>}
            {details && details.length > 0 && (
                <ul className="mt-1 space-y-0.5 border-l-2 pl-3 text-xs text-muted-foreground/80">
                    {details.map((detail, index) => (
                        <li key={index} className="flex justify-between gap-3">
                            <span className="truncate">{detail.label}</span>
                            <span className="shrink-0 tabular-nums">{detail.working}</span>
                        </li>
                    ))}
                </ul>
            )}
        </div>
    );
}

/**
 * Compare estimated fees and payouts across plans using the same ticket prices and
 * quantities.
 */
export default function Pricing({ plans, addons, defaults, initial }: PricingProps) {
    const { t, locale } = useTrans();
    const money = (paisa: number) => formatMoney(paisa, { locale });

    const http = useHttp<FeeInput, FeeResult>({ ...defaults, addons: { ...defaults.addons } });
    const { data, setData } = http;
    const [result, setResult] = useState<FeeResult | null>(initial);
    const firstRun = useRef(true);
    const inputKey = JSON.stringify(data);

    /**
     * Use the initial quote from the server on first render. After an edit, wait for typing
     * to pause and cancel any previous calculation before requesting the next one.
     */
    useEffect(() => {
        if (firstRun.current) {
            firstRun.current = false;

            return;
        }

        const timer = window.setTimeout(() => {
            http.cancel();
            http.post(route('pricing.calculate'), { onSuccess: (response) => setResult(response) }).catch(() => {});
        }, 250);

        return () => window.clearTimeout(timer);
        // eslint-disable-next-line react-hooks/exhaustive-deps
    }, [inputKey]);

    const cardPlans = plans.filter((p) => p.per_event_price === null);
    const perEventPlan = plans.find((p) => p.per_event_price !== null);
    const planId = data.plan;
    const plan = plans.find((p) => p.slug === planId) ?? plans[0];
    const tickets = data.tickets;
    const feeMode = data.fee_mode;
    const breakdown = result?.breakdown;
    const best = result?.comparison[0];
    const current = result?.comparison.find((row) => row.plan === planId);
    // Read the mode from the result, so the explanation always matches the numbers shown.
    const passOn = breakdown?.fee_mode === 'pass_on';
    const paidLines = breakdown?.lines.filter((line) => line.price > 0 && line.quantity > 0) ?? [];

    const currentRate = breakdown ? planRate(t, { commission_bps: breakdown.rate_bps, per_ticket_fixed: breakdown.per_ticket_fixed }, money) : '';
    const hasVolumeDiscounts = plans.some((p) => p.tiers.some((tier) => tier.commission_bps < p.commission_bps));

    const setPlanId = (slug: string) => setData('plan', slug);
    const setFeeMode = (mode: FeeMode) => setData('fee_mode', mode);
    const setTickets = (update: (current: TicketLine[]) => TicketLine[]) => setData('tickets', update(data.tickets));
    const setAddon = (slug: string, quantity: number) => setData('addons', { ...data.addons, [slug]: quantity });
    const updateTicket = (index: number, changes: Partial<TicketLine>) => setTickets((current) => current.map((ticket, i) => (i === index ? { ...ticket, ...changes } : ticket)));
    const errorText = Object.values(http.errors)[0];

    return (
        <>
            <Head title={t('Pricing & fee calculator')} />

            <section className="border-b">
                <div className="mx-auto max-w-7xl px-4 py-12 text-center sm:py-16">
                    <Badge variant="accent">{t('No hidden fees. Ever.')}</Badge>
                    <h1 className="mx-auto mt-4 max-w-3xl text-4xl font-bold tracking-tight text-balance sm:text-5xl">{t('Know your payout before you sell a single ticket.')}</h1>
                    <p className="mx-auto mt-4 max-w-2xl text-lg text-muted-foreground">{t('Free events are always free. Pick a plan, enter your tickets and see every taka.')}</p>
                </div>
            </section>

            <div className="mx-auto max-w-7xl space-y-16 px-4 py-12">
                <section aria-label={t('Plans')} className="grid gap-4 md:grid-cols-3">
                    {cardPlans.map((p, index) => (
                        <Card key={p.slug} className={cn('flex flex-col p-6', p.slug === 'growth' && 'border-primary ring-1 ring-primary')}>
                            <div className="flex items-center justify-between">
                                <h2 className="text-lg font-bold">{t(p.name)}</h2>
                                {p.slug === 'growth' && <Badge>{t('Most popular')}</Badge>}
                            </div>
                            <p className="mt-4">
                                <span className="text-3xl font-bold tabular-nums">{p.monthly_price === 0 ? t('Free') : money(p.monthly_price)}</span>
                                {p.monthly_price > 0 && <span className="text-muted-foreground"> / {t('month')}</span>}
                            </p>
                            <p className="mt-1 text-sm text-muted-foreground">
                                {planRate(t, p, money)}
                            </p>
                            <ul className="mt-6 mb-6 flex-1 space-y-2.5 text-sm">
                                {planHighlights(p, cardPlans[index - 1]).map(([key, replacements]) => (
                                    <li key={key} className="flex gap-2">
                                        <Check className="mt-0.5 size-4 shrink-0 text-success" aria-hidden /> {t(key, replacements)}
                                    </li>
                                ))}
                            </ul>
                            <Button variant={p.slug === planId ? 'default' : 'outline'} className="mt-auto w-full" onClick={() => setPlanId(p.slug)}>
                                {p.slug === planId ? t('Selected in calculator') : t('Try in calculator')}
                            </Button>
                        </Card>
                    ))}
                </section>

                {perEventPlan && (
                    <Card className="-mt-8 flex flex-col gap-3 p-5 sm:flex-row sm:items-center sm:justify-between">
                        <div>
                            <p className="font-semibold">{t('Running a single event?')}</p>
                            <p className="text-sm text-muted-foreground">
                                {t(':plan: :price once, then :rate. No subscription.', {
                                    plan: t(perEventPlan.name),
                                    price: money(perEventPlan.per_event_price ?? 0),
                                    rate: planRate(t, perEventPlan, money),
                                })}
                            </p>
                        </div>
                        <Button variant="outline" onClick={() => setPlanId(perEventPlan.slug)}>
                            {perEventPlan.slug === planId ? t('Selected in calculator') : t('Try in calculator')}
                        </Button>
                    </Card>
                )}

                <section id="calculator" aria-labelledby="calc-heading" className="grid gap-8 lg:grid-cols-[1fr_24rem]">
                    <div>
                        <h2 id="calc-heading" className="text-2xl font-bold tracking-tight">{t('Fee calculator')}</h2>
                        {hasVolumeDiscounts && <p className="mt-1 text-muted-foreground">{t('Volume discounts apply automatically as your audience grows.')}</p>}

                        <div className="mt-6 grid gap-2 sm:grid-cols-2 xl:grid-cols-4" role="radiogroup" aria-label={t('Plan')}>
                            {plans.map((p) => (
                                <button
                                    key={p.slug}
                                    type="button"
                                    role="radio"
                                    aria-checked={p.slug === planId}
                                    onClick={() => setPlanId(p.slug)}
                                    className={cn('rounded-xl border p-3 text-left text-sm', p.slug === planId ? 'border-primary bg-accent/50 ring-1 ring-primary' : 'hover:border-foreground/30')}
                                >
                                    <span className="block font-semibold">{t(p.name)}</span>
                                    <span className="text-muted-foreground">{planRate(t, p, money)}</span>
                                </button>
                            ))}
                        </div>

                        <Card className="mt-6 p-5">
                            <h3 className="font-semibold">{t('Your tickets')}</h3>
                            <div className="mt-4 space-y-3">
                                <div className="hidden grid-cols-[1fr_8rem_7rem_2.5rem] gap-3 text-xs font-medium text-muted-foreground sm:grid">
                                    <span>{t('Ticket name')}</span>
                                    <span>{t('Price (৳)')}</span>
                                    <span>{t('Quantity')}</span>
                                </div>
                                {tickets.map((ticket, index) => (
                                    <div key={index} className="grid grid-cols-2 gap-3 sm:grid-cols-[1fr_8rem_7rem_2.5rem]">
                                        <Input aria-label={t('Ticket name')} className="col-span-2 sm:col-span-1" value={ticket.name} onChange={(e) => updateTicket(index, { name: e.target.value })} />
                                        <Input
                                            aria-label={t('Price (৳)')}
                                            type="number"
                                            min={0}
                                            inputMode="numeric"
                                            value={ticket.price / 100}
                                            onChange={(e) => updateTicket(index, { price: Math.max(0, Math.round(Number(e.target.value) * 100)) })}
                                        />
                                        <Input
                                            aria-label={t('Quantity')}
                                            type="number"
                                            min={0}
                                            inputMode="numeric"
                                            value={ticket.quantity}
                                            onChange={(e) => updateTicket(index, { quantity: Math.max(0, Math.round(Number(e.target.value))) })}
                                        />
                                        <Button
                                            variant="ghost"
                                            size="icon"
                                            className="hidden size-11 sm:inline-flex"
                                            onClick={() => setTickets((current) => current.filter((_, i) => i !== index))}
                                            disabled={tickets.length === 1}
                                            aria-label={t('Remove :name', { name: ticket.name })}
                                        >
                                            <Trash2 />
                                        </Button>
                                    </div>
                                ))}
                            </div>
                            <Button variant="outline" size="sm" className="mt-4" onClick={() => setTickets((current) => [...current, { name: t('New ticket'), price: 50000, quantity: 50 }])}
                                disabled={tickets.length >= 20}>
                                <Plus /> {t('Add ticket type')}
                            </Button>

                            <Separator className="my-5" />

                            <div className="flex items-start justify-between gap-4">
                                <div>
                                    <p className="font-medium">{t('Buyer pays the fees')}</p>
                                    <p className="text-sm text-muted-foreground">
                                        {feeMode === 'pass_on' ? t('Fees are added to the ticket price; you keep the full face value.') : t('You absorb the fees; buyers pay exactly the face value.')}
                                    </p>
                                </div>
                                <Toggle label={t('Buyer pays the fees')} checked={feeMode === 'pass_on'} onChange={(on) => setFeeMode(on ? 'pass_on' : 'absorb')} />
                            </div>

                            <Separator className="my-5" />

                            <h3 className="font-semibold">{t('Add-ons')}</h3>
                            <ul className="mt-3 space-y-3">
                                {addons.map((addon) => {
                                    const quantity = data.addons[addon.slug] ?? 0;

                                    return (
                                        <li key={addon.slug} className="flex items-center justify-between gap-4">
                                            <Label htmlFor={`addon-${addon.slug}`} className="font-normal">
                                                {t(addon.name)}{' '}
                                                <span className="text-muted-foreground">
                                                    · {money(addon.price)}
                                                    {addon.unit_label && ` / ${t(addon.unit_label)}`}
                                                </span>
                                            </Label>
                                            {addon.pricing === 'per_unit' ? (
                                                <Input
                                                    id={`addon-${addon.slug}`}
                                                    type="number"
                                                    min={0}
                                                    className="w-24"
                                                    value={quantity}
                                                    onChange={(e) => setAddon(addon.slug, Math.max(0, Math.round(Number(e.target.value))))}
                                                />
                                            ) : (
                                                <Toggle label={t(addon.name)} checked={quantity > 0} onChange={(on) => setAddon(addon.slug, on ? 1 : 0)} />
                                            )}
                                        </li>
                                    );
                                })}
                            </ul>
                        </Card>
                    </div>

                    <aside className="lg:sticky lg:top-24 lg:self-start" aria-live="polite" aria-busy={http.processing}>
                        <Card className="p-5">
                            <div className="flex items-center justify-between gap-2">
                                <p className="text-sm text-muted-foreground">{t('Your estimated payout')}</p>
                                {http.processing && <Loader2 className="size-4 animate-spin text-muted-foreground" aria-label={t('Updating')} />}
                            </div>
                            {breakdown ? (
                                <>
                                    <p className={cn('mt-1 text-4xl font-bold tracking-tight tabular-nums', breakdown.payout >= 0 ? 'text-success' : 'text-destructive')}>{money(breakdown.payout)}</p>
                                    <p className="mt-1 text-sm text-muted-foreground">
                                        {t(':count tickets · effective fee :rate', { count: breakdown.attendees.toLocaleString(), rate: formatBps(breakdown.effective_bps) })}
                                    </p>

                                    {errorText && <p className="mt-3 rounded-lg bg-destructive/10 p-3 text-sm text-destructive">{errorText}</p>}

                                    <Separator className="my-4" />

                                    <dl className="space-y-3">
                                        <Row
                                            label={t('Ticket sales (before fees)')}
                                            value={money(breakdown.gross)}
                                            hint={t('Ticket price × number of tickets')}
                                            details={paidLines.map((line) => ({ label: line.name, working: `${money(line.price)} × ${line.quantity.toLocaleString()} = ${money(line.price * line.quantity)}` }))}
                                        />
                                        <Row
                                            label={t('Platform fee')}
                                            value={money(breakdown.commission)}
                                            negative={!passOn}
                                            hint={
                                                passOn
                                                    ? t(':rate, rounded so buyers pay whole taka. Paid by buyers.', { rate: currentRate })
                                                    : t(':rate. Taken from your sales.', { rate: currentRate })
                                            }
                                            details={paidLines.map((line) => ({ label: line.name, working: `${money(line.commission_per_ticket)} × ${line.quantity.toLocaleString()} = ${money(line.commission_per_ticket * line.quantity)}` }))}
                                        />
                                        <Row
                                            label={t('Payment gateway fee')}
                                            value={money(breakdown.gateway_fee)}
                                            negative={!passOn}
                                            hint={passOn ? t('Charged by bKash, EPS or card networks on the ticket price. Paid by buyers.') : t('Charged by bKash, EPS or card networks. Taken from your sales.')}
                                            details={paidLines.map((line) => ({ label: line.name, working: `${money(line.gateway_per_ticket)} × ${line.quantity.toLocaleString()} = ${money(line.gateway_per_ticket * line.quantity)}` }))}
                                        />
                                        {breakdown.addons > 0 && (
                                            <Row
                                                label={t('Add-ons')}
                                                value={money(breakdown.addons)}
                                                negative
                                                details={breakdown.addon_lines.map((addon) => ({ label: addon.name, working: `${addon.quantity.toLocaleString()} → ${money(addon.total)}` }))}
                                            />
                                        )}
                                        {breakdown.vat_bps > 0 && (
                                            <Row
                                                label={t('VAT (:rate) on our fees', { rate: formatBps(breakdown.vat_bps) })}
                                                value={money(breakdown.vat)}
                                                negative
                                                hint={
                                                    breakdown.addons > 0
                                                        ? `${formatBps(breakdown.vat_bps)} × (${money(breakdown.commission)} + ${money(breakdown.addons)})`
                                                        : `${formatBps(breakdown.vat_bps)} × ${money(breakdown.commission)}`
                                                }
                                            />
                                        )}
                                    </dl>

                                    <div className="mt-4 rounded-lg bg-muted/60 p-3 text-xs">
                                        <p className="font-semibold text-foreground">{t('How your payout is worked out')}</p>
                                        <p className="mt-1 text-muted-foreground tabular-nums">
                                            {[money(breakdown.gross), ...(passOn ? [] : [money(breakdown.commission), money(breakdown.gateway_fee)]), ...(breakdown.addons > 0 ? [money(breakdown.addons)] : []), ...(breakdown.vat > 0 ? [money(breakdown.vat)] : [])].join(' − ')} ={' '}
                                            <span className="font-semibold text-foreground">{money(breakdown.payout)}</span>
                                        </p>
                                        <p className="mt-1 text-muted-foreground">
                                            {breakdown.vat_bps > 0
                                                ? passOn
                                                    ? t('Ticket sales, minus VAT on our fees. Buyers pay the platform and gateway fees on top of the ticket price.')
                                                    : t('Ticket sales, minus our fee, the gateway fee and VAT.')
                                                : passOn
                                                  ? t('Buyers pay the platform and gateway fees on top of the ticket price.')
                                                  : t('Ticket sales, minus our fee and the gateway fee.')}
                                        </p>
                                    </div>

                                    <Separator className="my-4" />

                                    <h3 className="text-sm font-semibold">{t('What buyers pay')}</h3>
                                    <ul className="mt-2 space-y-1.5 text-sm">
                                        {breakdown.lines.map((line, index) => (
                                            <li key={index} className="flex justify-between gap-4">
                                                <span className="truncate text-muted-foreground">{line.name}</span>
                                                <span className="text-right tabular-nums">
                                                    <span className="font-medium">{line.price === 0 ? t('Free') : money(line.buyer_price)}</span>
                                                    {line.price > 0 && line.buyer_price !== line.price && (
                                                        <span className="block text-xs text-muted-foreground/80">
                                                            {money(line.price)} + {money(line.commission_per_ticket)} + {money(line.gateway_per_ticket)}
                                                        </span>
                                                    )}
                                                </span>
                                            </li>
                                        ))}
                                    </ul>

                                    {best && current && best.plan !== planId && best.net > current.net && (
                                        <div className="mt-5 rounded-xl bg-accent p-4 text-sm text-accent-foreground">
                                            <p className="flex items-center gap-1.5 font-semibold">
                                                <Sparkles className="size-4" aria-hidden /> {t(':plan saves you money', { plan: t(best.name) })}
                                            </p>
                                            <p className="mt-1">{t('For this event you would keep :amount more, after paying for the plan.', { amount: money(best.net - current.net) })}</p>
                                            <button type="button" className="mt-2 font-semibold underline" onClick={() => setPlanId(best.plan)}>
                                                {t('Switch to :plan', { plan: t(best.name) })}
                                            </button>
                                        </div>
                                    )}

                                    {result && result.comparison.length > 1 && (
                                        <>
                                            <Separator className="my-4" />
                                            <h3 className="text-sm font-semibold">{t('Compare plans for this event')}</h3>
                                            <table className="mt-2 w-full text-sm">
                                                <thead className="sr-only">
                                                    <tr>
                                                        <th>{t('Plan')}</th>
                                                        <th>{t('Plan cost')}</th>
                                                        <th>{t('You keep')}</th>
                                                    </tr>
                                                </thead>
                                                <tbody>
                                                    {result.comparison.map((row) => (
                                                        <tr key={row.plan} className={cn(row.plan === planId && 'font-semibold')}>
                                                            <td className="py-1">{t(row.name)}</td>
                                                            <td className="py-1 text-right text-muted-foreground tabular-nums">{row.plan_cost === 0 ? t('Free') : `−${money(row.plan_cost)}`}</td>
                                                            <td className="py-1 text-right tabular-nums">{money(row.net)}</td>
                                                        </tr>
                                                    ))}
                                                </tbody>
                                            </table>
                                        </>
                                    )}
                                </>
                            ) : (
                                <div className="mt-2 space-y-2" aria-hidden>
                                    <div className="h-9 w-2/3 animate-pulse rounded bg-muted" />
                                    <div className="h-4 w-1/2 animate-pulse rounded bg-muted" />
                                </div>
                            )}
                        </Card>
                        <p className="mt-3 px-1 text-xs text-muted-foreground">{t('Estimate only. Gateway fees depend on how buyers pay. Final fees are shown before you publish.')}</p>
                        <Link href={route('organizer.register')} className="mt-4 block">
                            <Button className="w-full">{t('Start selling with :plan', { plan: t(plan?.name ?? '') })}</Button>
                        </Link>
                    </aside>
                </section>
            </div>
        </>
    );
}

Pricing.layout = (page: ReactNode) => <PublicLayout>{page}</PublicLayout>;
