import { Head } from '@inertiajs/react';
import { Check, Plus, Sparkles, Trash2 } from 'lucide-react';
import { useMemo, useState, type ReactNode } from 'react';
import { Button } from '@/components/ui/button';
import { Toggle } from '@/components/ui/controls';
import { Input, Label } from '@/components/ui/input';
import { Badge, Card, Separator } from '@/components/ui/primitives';
import { useTrans } from '@/hooks/use-trans';
import PublicLayout from '@/layouts/public-layout';
import { ADDONS, calculateFees, formatBps, PLANS, recommendPlan, type AddonId, type FeeMode, type PlanId, type TicketLine } from '@/lib/fees';
import { formatMoney } from '@/lib/money';
import { cn } from '@/lib/utils';

const DEFAULT_TICKETS: TicketLine[] = [
    { name: 'General', price: 100000, quantity: 400 },
    { name: 'VIP', price: 300000, quantity: 100 },
];

function Row({ label, value, strong, negative }: { label: string; value: string; strong?: boolean; negative?: boolean }) {
    return (
        <div className={cn('flex justify-between gap-4 text-sm', strong && 'text-base font-bold')}>
            <dt className={cn(!strong && 'text-muted-foreground')}>{label}</dt>
            <dd className={cn('tabular-nums', negative && 'text-muted-foreground')}>{value}</dd>
        </div>
    );
}

export default function Pricing() {
    const { t, locale } = useTrans();
    const money = (paisa: number) => formatMoney(paisa, { locale });

    const [planId, setPlanId] = useState<PlanId>('starter');
    const [tickets, setTickets] = useState<TicketLine[]>(DEFAULT_TICKETS);
    const [feeMode, setFeeMode] = useState<FeeMode>('pass_on');
    const [addons, setAddons] = useState<Partial<Record<AddonId, number>>>({ sms: 0 });

    const plan = PLANS.find((p) => p.id === planId) ?? PLANS[0];
    const result = useMemo(() => calculateFees({ plan, tickets, feeMode, addons }), [plan, tickets, feeMode, addons]);
    const ranking = useMemo(() => recommendPlan({ tickets, feeMode, addons }), [tickets, feeMode, addons]);
    const best = ranking[0];

    const updateTicket = (index: number, changes: Partial<TicketLine>) => setTickets((current) => current.map((ticket, i) => (i === index ? { ...ticket, ...changes } : ticket)));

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
                    {PLANS.map((p) => (
                        <Card key={p.id} className={cn('flex flex-col p-6', p.id === 'growth' && 'border-primary ring-1 ring-primary')}>
                            <div className="flex items-center justify-between">
                                <h2 className="text-lg font-bold">{t(p.name)}</h2>
                                {p.id === 'growth' && <Badge>{t('Most popular')}</Badge>}
                            </div>
                            <p className="mt-4">
                                <span className="text-3xl font-bold tabular-nums">{p.monthly === 0 ? t('Free') : money(p.monthly)}</span>
                                {p.monthly > 0 && <span className="text-muted-foreground"> / {t('month')}</span>}
                            </p>
                            <p className="mt-1 text-sm text-muted-foreground">
                                {t(':rate + :fixed per paid ticket', { rate: formatBps(p.rateBps), fixed: money(p.perTicketFixed) })}
                            </p>
                            <ul className="mt-6 mb-6 flex-1 space-y-2.5 text-sm">
                                {p.highlights.map((item) => (
                                    <li key={item} className="flex gap-2">
                                        <Check className="mt-0.5 size-4 shrink-0 text-success" aria-hidden /> {t(item)}
                                    </li>
                                ))}
                            </ul>
                            <Button variant={p.id === planId ? 'default' : 'outline'} className="mt-auto w-full" onClick={() => setPlanId(p.id)}>
                                {p.id === planId ? t('Selected in calculator') : t('Try in calculator')}
                            </Button>
                        </Card>
                    ))}
                </section>

                <section id="calculator" aria-labelledby="calc-heading" className="grid gap-8 lg:grid-cols-[1fr_24rem]">
                    <div>
                        <h2 id="calc-heading" className="text-2xl font-bold tracking-tight">{t('Fee calculator')}</h2>
                        <p className="mt-1 text-muted-foreground">{t('Volume discounts apply automatically as your audience grows.')}</p>

                        <div className="mt-6 grid gap-2 sm:grid-cols-3" role="radiogroup" aria-label={t('Plan')}>
                            {PLANS.map((p) => (
                                <button
                                    key={p.id}
                                    type="button"
                                    role="radio"
                                    aria-checked={p.id === planId}
                                    onClick={() => setPlanId(p.id)}
                                    className={cn('rounded-xl border p-3 text-left text-sm', p.id === planId ? 'border-primary bg-accent/50 ring-1 ring-primary' : 'hover:border-foreground/30')}
                                >
                                    <span className="block font-semibold">{t(p.name)}</span>
                                    <span className="text-muted-foreground">{formatBps(p.rateBps)} + {money(p.perTicketFixed)}</span>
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
                            <Button variant="outline" size="sm" className="mt-4" onClick={() => setTickets((current) => [...current, { name: t('New ticket'), price: 50000, quantity: 50 }])}>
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
                                {(Object.keys(ADDONS) as AddonId[]).map((id) => {
                                    const addon = ADDONS[id];

                                    return (
                                        <li key={id} className="flex items-center justify-between gap-4">
                                            <Label htmlFor={`addon-${id}`} className="font-normal">
                                                {t(addon.label)} <span className="text-muted-foreground">· {money(addon.price)}</span>
                                            </Label>
                                            {addon.perUnit ? (
                                                <Input
                                                    id={`addon-${id}`}
                                                    type="number"
                                                    min={0}
                                                    className="w-24"
                                                    value={addons[id] ?? 0}
                                                    onChange={(e) => setAddons({ ...addons, [id]: Math.max(0, Math.round(Number(e.target.value))) })}
                                                />
                                            ) : (
                                                <Toggle label={t(addon.label)} checked={(addons[id] ?? 0) > 0} onChange={(on) => setAddons({ ...addons, [id]: on ? 1 : 0 })} />
                                            )}
                                        </li>
                                    );
                                })}
                            </ul>
                        </Card>
                    </div>

                    <aside className="lg:sticky lg:top-24 lg:self-start" aria-live="polite">
                        <Card className="p-5">
                            <p className="text-sm text-muted-foreground">{t('Your estimated payout')}</p>
                            <p className="mt-1 text-4xl font-bold tracking-tight text-success tabular-nums">{money(result.payout)}</p>
                            <p className="mt-1 text-sm text-muted-foreground">
                                {t(':count tickets · effective fee :rate', { count: result.attendees.toLocaleString(), rate: formatBps(result.effectiveBps) })}
                            </p>

                            <Separator className="my-4" />

                            <dl className="space-y-2">
                                <Row label={t('Ticket sales (face value)')} value={money(result.gross)} />
                                <Row label={t('Platform fee (:rate + :fixed)', { rate: formatBps(result.rateBps), fixed: money(plan.perTicketFixed) })} value={money(result.commission)} negative />
                                <Row label={t('Payment gateway fee')} value={money(result.gatewayFee)} negative />
                                {result.addons > 0 && <Row label={t('Add-ons')} value={money(result.addons)} negative />}
                                <Row label={t('VAT (15%) on our fees')} value={money(result.vat)} negative />
                                <p className="text-xs text-muted-foreground">
                                    {feeMode === 'pass_on' ? t('Platform and gateway fees are paid by buyers.') : t('Platform and gateway fees are deducted from your sales.')}
                                </p>
                            </dl>

                            <Separator className="my-4" />

                            <h3 className="text-sm font-semibold">{t('What buyers pay')}</h3>
                            <ul className="mt-2 space-y-1.5 text-sm">
                                {result.lines.map((line, index) => (
                                    <li key={index} className="flex justify-between gap-4">
                                        <span className="truncate text-muted-foreground">{line.name}</span>
                                        <span className="font-medium tabular-nums">{line.price === 0 ? t('Free') : money(line.buyerPrice)}</span>
                                    </li>
                                ))}
                            </ul>

                            {best.plan.id !== planId && (
                                <div className="mt-5 rounded-xl bg-accent p-4 text-sm text-accent-foreground">
                                    <p className="flex items-center gap-1.5 font-semibold">
                                        <Sparkles className="size-4" aria-hidden /> {t(':plan saves you money', { plan: t(best.plan.name) })}
                                    </p>
                                    <p className="mt-1">
                                        {t('For this event you would keep :amount more, after one month of subscription.', {
                                            amount: money(best.netAfterSubscription - (ranking.find((r) => r.plan.id === planId)?.netAfterSubscription ?? 0)),
                                        })}
                                    </p>
                                    <button type="button" className="mt-2 font-semibold underline" onClick={() => setPlanId(best.plan.id)}>
                                        {t('Switch to :plan', { plan: t(best.plan.name) })}
                                    </button>
                                </div>
                            )}
                        </Card>
                        <p className="mt-3 px-1 text-xs text-muted-foreground">{t('Estimate only. Gateway fees depend on how buyers pay. Final fees are shown before you publish.')}</p>
                    </aside>
                </section>
            </div>
        </>
    );
}

Pricing.layout = (page: ReactNode) => <PublicLayout>{page}</PublicLayout>;
