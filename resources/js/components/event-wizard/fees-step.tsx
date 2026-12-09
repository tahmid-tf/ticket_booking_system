import { useForm } from '@inertiajs/react';
import { Info } from 'lucide-react';
import { Input } from '@/components/ui/input';
import { Badge, Card, Skeleton } from '@/components/ui/primitives';
import { useAutosave } from '@/hooks/use-autosave';
import { useTrans } from '@/hooks/use-trans';
import type { EditorEvent, EditorProps, EventFees } from '@/lib/events';
import { formatBps, type FeeMode } from '@/lib/fees';
import { formatMoney } from '@/lib/money';
import { cn } from '@/lib/utils';
import { CheckboxRow, InlineError, SectionCard, StepFooter } from './shared';

type FeesForm = {
    fee_mode: FeeMode;
    uses_pay_per_event: boolean;
    addons: Record<string, number>;
};

function Choice({ selected, onSelect, title, body, disabled }: { selected: boolean; onSelect: () => void; title: string; body: string; disabled?: boolean }) {
    return (
        <button
            type="button"
            role="radio"
            aria-checked={selected}
            onClick={onSelect}
            disabled={disabled}
            className={cn('grid gap-1 rounded-lg border p-4 text-left disabled:opacity-60', selected && 'border-primary bg-primary/5 ring-1 ring-primary')}
        >
            <span className="font-semibold">{title}</span>
            <span className="text-sm text-muted-foreground">{body}</span>
        </button>
    );
}

export function FeePanel({ fees, processing }: { fees: EventFees | null; processing?: boolean }) {
    const { t, locale } = useTrans();
    const money = (paisa: number) => formatMoney(paisa, { locale });

    if (!fees) {
        return (
            <Card className="p-5 text-sm text-muted-foreground">
                {processing ? <Skeleton className="h-40" /> : t('Add tickets with a price to see your payout.')}
            </Card>
        );
    }

    const { breakdown } = fees;
    const rows: [string, number, boolean?][] = [
        [t('Ticket sales'), breakdown.gross],
        [t('Platform fee (:rate + :fixed per ticket)', { rate: formatBps(breakdown.rate_bps), fixed: money(breakdown.per_ticket_fixed) }), -breakdown.commission, breakdown.fee_mode === 'pass_on'],
        [t('Payment processing'), -breakdown.gateway_fee, breakdown.fee_mode === 'pass_on'],
        [t('Add-ons'), -breakdown.addons],
        [t('VAT (:rate) on our fees', { rate: formatBps(breakdown.vat_bps) }), -breakdown.vat],
        ...(fees.plan_cost > 0 ? [[t(':plan fee', { plan: fees.plan.name }), -fees.plan_cost] as [string, number]] : []),
    ];

    return (
        <Card className={cn('overflow-hidden transition-opacity', processing && 'opacity-60')} aria-busy={processing}>
            <div className="border-b p-5">
                <p className="text-sm text-muted-foreground">{t('Your payout if every ticket sells')}</p>
                <p className="mt-1 text-3xl font-bold tabular-nums">{money(fees.net)}</p>
                <p className="mt-1 text-xs text-muted-foreground">{t('Effective fee :rate · :plan plan', { rate: formatBps(breakdown.effective_bps), plan: fees.plan.name })}</p>
            </div>
            <table className="w-full text-sm">
                <caption className="sr-only">{t('Buyer prices')}</caption>
                <thead>
                    <tr className="text-left text-xs text-muted-foreground">
                        <th className="px-5 pt-4 pb-2 font-medium">{t('Ticket')}</th>
                        <th className="px-2 pt-4 pb-2 text-right font-medium">{t('Your price')}</th>
                        <th className="px-5 pt-4 pb-2 text-right font-medium">{t('Buyer pays')}</th>
                    </tr>
                </thead>
                <tbody>
                    {breakdown.lines.map((line, index) => (
                        <tr key={index} className="border-t">
                            <td className="px-5 py-2">
                                {line.name} <span className="text-muted-foreground">× {line.quantity}</span>
                            </td>
                            <td className="px-2 py-2 text-right tabular-nums">{money(line.price)}</td>
                            <td className="px-5 py-2 text-right font-semibold tabular-nums">{money(line.buyer_price)}</td>
                        </tr>
                    ))}
                </tbody>
            </table>
            <dl className="grid gap-2 border-t p-5 text-sm">
                {rows.map(([label, amount, paidByBuyer]) => (
                    <div key={label} className="flex justify-between gap-4">
                        <dt className="text-muted-foreground">
                            {label}
                            {paidByBuyer && <span className="ml-1 text-xs">({t('paid by buyers')})</span>}
                        </dt>
                        <dd className={cn('tabular-nums', paidByBuyer && 'text-muted-foreground line-through')}>{money(amount)}</dd>
                    </div>
                ))}
            </dl>
        </Card>
    );
}

export function FeesStep({ event, fees, addons, plans, canManage = true }: EditorProps & { event: EditorEvent }) {
    const { t, locale } = useTrans();
    const money = (paisa: number) => formatMoney(paisa, { locale });
    const form = useForm<FeesForm>({
        fee_mode: event.fee_mode,
        uses_pay_per_event: event.uses_pay_per_event,
        addons: { ...event.addons },
    });
    const { status } = useAutosave(form, route('organizer.events.fees', event.ulid), { enabled: canManage, delay: 400 });
    const { data, setData, errors } = form;
    const locked = event.has_sales;

    const setAddon = (slug: string, quantity: number) => setData('addons', { ...data.addons, [slug]: Math.max(0, quantity) });

    return (
        <div className="grid min-w-0 gap-6 lg:grid-cols-[1fr_22rem] lg:items-start">
            <fieldset disabled={!canManage} className="grid min-w-0 gap-6">
                <SectionCard title={t('Who pays the fees?')} description={locked ? t('Fees cannot change after tickets are sold.') : undefined}>
                    <div className="grid gap-3 sm:grid-cols-2" role="radiogroup" aria-label={t('Fee mode')}>
                        <Choice selected={data.fee_mode === 'pass_on'} onSelect={() => setData('fee_mode', 'pass_on')} disabled={locked} title={t('Buyers pay the fees')} body={t('Fees are added to the ticket price. You keep your full price.')} />
                        <Choice selected={data.fee_mode === 'absorb'} onSelect={() => setData('fee_mode', 'absorb')} disabled={locked} title={t('I absorb the fees')} body={t('Buyers pay exactly your price. Fees come out of your payout.')} />
                    </div>
                    <InlineError message={errors.fee_mode} />
                </SectionCard>

                {plans.pay_per_event && (
                    <SectionCard title={t('Plan for this event')}>
                        <div className="grid gap-3 sm:grid-cols-2" role="radiogroup" aria-label={t('Plan')}>
                            <Choice
                                selected={!data.uses_pay_per_event}
                                onSelect={() => setData('uses_pay_per_event', false)}
                                disabled={locked}
                                title={t('My :plan plan', { plan: plans.current?.name ?? '' })}
                                body={t(':rate + :fixed per ticket', { rate: formatBps(plans.current?.commission_bps ?? 0), fixed: money(plans.current?.per_ticket_fixed ?? 0) })}
                            />
                            <Choice
                                selected={data.uses_pay_per_event}
                                onSelect={() => setData('uses_pay_per_event', true)}
                                disabled={locked}
                                title={t('Pay per event: :price', { price: money(plans.pay_per_event.per_event_price ?? 0) })}
                                body={t('Lower rates for this event only: :rate + :fixed per ticket', { rate: formatBps(plans.pay_per_event.commission_bps), fixed: money(plans.pay_per_event.per_ticket_fixed) })}
                            />
                        </div>
                    </SectionCard>
                )}

                <SectionCard title={t('Add-ons')} description={t('Optional extras, deducted from your payout.')}>
                    <ul className="grid gap-3">
                        {addons.map((addon) => {
                            const auto = addon.slug === 'seat-map';
                            const quantity = data.addons[addon.slug] ?? 0;

                            return (
                                <li key={addon.slug} className="flex flex-wrap items-center justify-between gap-3 rounded-lg border p-4">
                                    <div className="min-w-0">
                                        <p className="font-medium">
                                            {t(addon.name)} {addon.included && <Badge variant="success">{t('Included in your plan')}</Badge>}
                                        </p>
                                        <p className="text-sm text-muted-foreground">
                                            {addon.description && `${t(addon.description)} · `}
                                            {addon.pricing === 'per_unit' ? t(':price per :unit', { price: money(addon.price), unit: t(addon.unit_label ?? 'unit') }) : money(addon.price)}
                                        </p>
                                    </div>
                                    {auto ? (
                                        <span className="text-sm text-muted-foreground">{event.seat_map_id ? (addon.included ? t('Free') : t('Added for seated events')) : t('Added when you use a seat map')}</span>
                                    ) : addon.pricing === 'per_event' ? (
                                        <CheckboxRow checked={quantity > 0} onChange={(checked) => setAddon(addon.slug, checked ? 1 : 0)} label={t('Add')} />
                                    ) : (
                                        <Input type="number" min={0} className="w-28" value={quantity} onChange={(e) => setAddon(addon.slug, Number(e.target.value))} aria-label={t('Quantity of :addon', { addon: t(addon.name) })} />
                                    )}
                                </li>
                            );
                        })}
                    </ul>
                    <InlineError message={errors.addons} />
                </SectionCard>

                <StepFooter step="fees" ulid={event.ulid} status={status} />
            </fieldset>

            <aside className="grid gap-3 lg:sticky lg:top-20">
                <FeePanel fees={fees} processing={form.processing} />
                <p className="flex gap-2 text-xs text-muted-foreground">
                    <Info className="size-4 shrink-0" />
                    {t('Payment processing is estimated from a typical mix of bKash, mobile banking and cards. The rates are locked when you publish.')}
                </p>
            </aside>
        </div>
    );
}
