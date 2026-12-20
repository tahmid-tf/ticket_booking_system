import { useForm } from '@inertiajs/react';
import { Plus, Trash2 } from 'lucide-react';
import { Button } from '@/components/ui/button';
import { Field, Input, NativeSelect } from '@/components/ui/input';
import { Badge } from '@/components/ui/primitives';
import { useAutosave } from '@/hooks/use-autosave';
import { useTrans } from '@/hooks/use-trans';
import { fieldError, paisaToTaka, takaToPaisa, type EditorEvent, type EditorProps, type PromoCodeForm, type TicketTypeForm } from '@/lib/events';
import { formatBps } from '@/lib/fees';
import { formatMoney } from '@/lib/money';
import { CheckboxRow, InlineError, SectionCard, StepFooter } from './shared';

type TicketsForm = {
    ticket_types: TicketTypeForm[];
    promo_codes: PromoCodeForm[];
};

const NEW_TICKET: TicketTypeForm = {
    id: null,
    name: '',
    description: null,
    price: 0,
    quantity: 0,
    min_per_order: 1,
    max_per_order: 10,
    is_seated: false,
    price_zone: null,
};

/** How the seat price becomes what a buyer pays. Hidden for free seats and when nothing is added. */
function PriceBreakdown({ saved }: { saved?: TicketTypeForm }) {
    const { t, locale } = useTrans();

    if (!saved?.fees || saved.buyer_price === undefined || saved.buyer_price === saved.price) {
        return null;
    }

    const { gateway, gateway_bps, service, rounding } = saved.fees;
    const rows: [string, number][] = [
        [t('Seat price'), saved.price],
        [gateway_bps === null ? t('Gateway charge') : t('Gateway charge (:rate)', { rate: formatBps(gateway_bps) }), gateway],
        [t('Service charge'), service],
        [t('Rounding'), rounding],
    ];

    return (
        <dl className="grid gap-1 text-sm text-muted-foreground tabular-nums">
            {rows
                .filter(([, amount]) => amount > 0)
                .map(([label, amount]) => (
                    <div key={label} className="flex justify-between gap-3">
                        <dt>{label}</dt>
                        <dd>{formatMoney(amount, { locale })}</dd>
                    </div>
                ))}
            <div className="flex justify-between gap-3 border-t pt-1 font-semibold text-foreground">
                <dt>{t('Buyer pays')}</dt>
                <dd>{formatMoney(saved.buyer_price, { locale })}</dd>
            </div>
        </dl>
    );
}

let nextRowKey = 0;

/** A key that stays the same when a new row gets its id, so saving never takes the cursor out of a field. */
function rowKey(): string {
    nextRowKey += 1;

    return `new-${nextRowKey}`;
}

/** Copy ids of newly created rows from the saved event back into the form, by position. */
function withIds<T extends { id: number | null }>(rows: T[], saved: { id: number | null }[]): T[] {
    return rows.map((row, index) => (row.id === null && saved[index]?.id ? { ...row, id: saved[index].id } : row));
}

/** Promo codes match by code, because rows without one yet are not saved. */
function withPromoIds(rows: PromoCodeForm[], saved: PromoCodeForm[]): PromoCodeForm[] {
    return rows.map((row) => (row.id === null ? { ...row, id: saved.find((item) => item.code === row.code)?.id ?? null } : row));
}

/**
 * Edit ticket types and promo codes together. Each save returns IDs for new rows so later
 * edits update the same records.
 */
export function TicketsStep({ event, venues, canManage = true }: EditorProps & { event: EditorEvent }) {
    const { t } = useTrans();
    const form = useForm<TicketsForm>({
        ticket_types: event.ticket_types.length > 0 ? event.ticket_types : [{ ...NEW_TICKET, key: rowKey(), name: t('VIP') }, { ...NEW_TICKET, key: rowKey(), name: t('Normal') }],
        promo_codes: event.promo_codes,
    });
    const { status } = useAutosave(form, route('organizer.events.tickets', event.ulid), {
        enabled: canManage,
        onSaved: (props) => {
            const saved = props.event as EditorEvent;
            form.setData((data) => ({
                ...data,
                ticket_types: withIds(data.ticket_types, saved.ticket_types),
                promo_codes: withPromoIds(data.promo_codes, saved.promo_codes),
            }));
        },
    });
    const { data, setData, errors } = form;

    const venue = venues.find((item) => item.id === event.venue_id) ?? null;
    const seatMap = venue?.seat_maps.find((map) => map.id === event.seat_map_id) ?? null;

    const updateTicket = (index: number, patch: Partial<TicketTypeForm>) => setData('ticket_types', data.ticket_types.map((row, i) => (i === index ? { ...row, ...patch } : row)));

    const updatePromo = (index: number, patch: Partial<PromoCodeForm>) => setData('promo_codes', data.promo_codes.map((row, i) => (i === index ? { ...row, ...patch } : row)));

    const totalSeats = data.ticket_types.reduce((total, row) => total + row.quantity, 0);

    /** The server works out the fees, so they show once the typed price is saved. */
    const savedPrice = (ticket: TicketTypeForm) => event.ticket_types.find((row) => row.id !== null && row.id === ticket.id && row.price === ticket.price);

    /**
     * Open the ticket's details when validation fails on a field the organizer would
     * otherwise have to expand to see.
     */
    const rowHasHiddenError = (index: number) => ['description', 'min_per_order', 'max_per_order'].some((field) => fieldError(errors, `ticket_types.${index}.${field}`));

    return (
        <fieldset disabled={!canManage} className="grid min-w-0 grid-cols-1 gap-6">
            <SectionCard
                title={t('Seats & prices')}
                description={t('Enter how many seats you have and what each one costs. Leave the number empty if you have none of that type.')}
            >
                <InlineError message={errors.ticket_types} />
                {data.ticket_types.map((ticket, index) => {
                    const error = (field: string) => fieldError(errors, `ticket_types.${index}.${field}`);
                    const sold = ticket.quantity_sold ?? 0;
                    const zone = seatMap?.zones.find((item) => item.key === ticket.price_zone);

                    return (
                        <div key={ticket.key ?? ticket.id} className="grid grid-cols-1 gap-4 rounded-lg border p-4">
                            <div className="grid items-start gap-4 sm:grid-cols-[2fr_1fr_1fr]">
                                <Field label={t('Seat type')} htmlFor={`ticket-${index}-name`} error={error('name')}>
                                    <Input id={`ticket-${index}-name`} value={ticket.name} onChange={(e) => updateTicket(index, { name: e.target.value })} placeholder={t('e.g. VIP, Normal')} />
                                </Field>
                                <Field label={t('Number of seats')} htmlFor={`ticket-${index}-quantity`} hint={ticket.is_seated ? t('Set by the seat map') : sold > 0 ? t(':count sold', { count: sold }) : undefined} error={error('quantity')}>
                                    <Input id={`ticket-${index}-quantity`} type="number" min={sold} step="1" inputMode="numeric" placeholder="0" value={(ticket.is_seated ? (zone?.seats ?? ticket.quantity) : ticket.quantity) || ''} onChange={(e) => updateTicket(index, { quantity: Number(e.target.value) })} disabled={ticket.is_seated} />
                                </Field>
                                <div className="grid min-w-0 grid-cols-1 gap-3">
                                    <Field label={t('Price per seat (৳)')} htmlFor={`ticket-${index}-price`} hint={ticket.price === 0 && ticket.quantity > 0 ? t('Free: buyers pay nothing') : undefined} error={error('price')}>
                                        <Input id={`ticket-${index}-price`} type="number" min={0} step="1" inputMode="decimal" placeholder="0" defaultValue={ticket.price === 0 && ticket.quantity === 0 ? '' : paisaToTaka(ticket.price)} onChange={(e) => updateTicket(index, { price: takaToPaisa(e.target.value) })} disabled={sold > 0} />
                                    </Field>
                                    <PriceBreakdown saved={savedPrice(ticket)} />
                                </div>
                            </div>
                            {seatMap && (
                                <div className="grid gap-4 sm:grid-cols-2">
                                    <CheckboxRow checked={ticket.is_seated} onChange={(checked) => updateTicket(index, { is_seated: checked, price_zone: checked ? (seatMap.zones[0]?.key ?? null) : null })} label={t('Seated ticket')} hint={t('Buyers pick a seat in the chosen zone.')} />
                                    {ticket.is_seated && (
                                        <Field label={t('Price zone')} htmlFor={`ticket-${index}-zone`} error={error('price_zone')}>
                                            <NativeSelect id={`ticket-${index}-zone`} value={ticket.price_zone ?? ''} onChange={(e) => updateTicket(index, { price_zone: e.target.value })}>
                                                {seatMap.zones.map((item) => (
                                                    <option key={item.key} value={item.key}>
                                                        {item.name}
                                                    </option>
                                                ))}
                                            </NativeSelect>
                                        </Field>
                                    )}
                                </div>
                            )}
                            <details className="group" open={rowHasHiddenError(index) || undefined}>
                                <summary className="cursor-pointer text-sm font-medium text-primary">{t('More options for this seat type')}</summary>
                                <div className="mt-4 grid gap-4">
                                    <Field label={t('Description (optional)')} htmlFor={`ticket-${index}-description`} error={error('description')}>
                                        <Input id={`ticket-${index}-description`} value={ticket.description ?? ''} onChange={(e) => updateTicket(index, { description: e.target.value || null })} maxLength={200} placeholder={t('e.g. Includes a drink and front-row standing')} />
                                    </Field>
                                </div>
                                <div className="mt-4 grid gap-4 sm:grid-cols-2">
                                    <Field label={t('Min per order')} htmlFor={`ticket-${index}-min`} error={error('min_per_order')}>
                                        <Input id={`ticket-${index}-min`} type="number" min={1} max={50} value={ticket.min_per_order} onChange={(e) => updateTicket(index, { min_per_order: Number(e.target.value) })} />
                                    </Field>
                                    <Field label={t('Max per order')} htmlFor={`ticket-${index}-max`} error={error('max_per_order')}>
                                        <Input id={`ticket-${index}-max`} type="number" min={1} max={50} value={ticket.max_per_order} onChange={(e) => updateTicket(index, { max_per_order: Number(e.target.value) })} />
                                    </Field>
                                </div>
                            </details>
                            <div className="flex justify-end">
                                <Button type="button" variant="ghost" size="sm" onClick={() => setData('ticket_types', data.ticket_types.filter((_, i) => i !== index))} disabled={sold > 0} title={sold > 0 ? t('Tickets with sales cannot be removed') : undefined}>
                                    <Trash2 /> {t('Remove')}
                                </Button>
                            </div>
                        </div>
                    );
                })}
                <div className="flex flex-wrap items-center justify-between gap-3">
                    <Button type="button" variant="outline" size="sm" onClick={() => setData('ticket_types', [...data.ticket_types, { ...NEW_TICKET, key: rowKey() }])} disabled={data.ticket_types.length >= 30}>
                        <Plus /> {t('Add another seat type')}
                    </Button>
                    <p className="text-sm font-medium tabular-nums">{t('Total seats: :count', { count: totalSeats.toLocaleString() })}</p>
                </div>
            </SectionCard>

            <SectionCard
                title={t('Promo codes')}
                description={t('Discounts buyers enter at checkout.')}
                action={
                    <Button type="button" variant="outline" size="sm" onClick={() => setData('promo_codes', [...data.promo_codes, { id: null, key: rowKey(), code: '', discount_type: 'percent', discount_value: 1000, max_uses: null }])} disabled={data.promo_codes.length >= 50}>
                        <Plus /> {t('Add code')}
                    </Button>
                }
            >
                <InlineError message={errors.promo_codes} />
                {data.promo_codes.length === 0 && <p className="text-sm text-muted-foreground">{t('No promo codes yet.')}</p>}
                {data.promo_codes.map((promo, index) => {
                    const error = (field: string) => fieldError(errors, `promo_codes.${index}.${field}`);

                    return (
                        <div key={promo.key ?? promo.id} className="grid items-start gap-3 rounded-lg border p-4 sm:grid-cols-[1.4fr_1fr_1fr_1fr_auto]">
                            <Field label={t('Code')} htmlFor={`promo-${index}-code`} hint={promo.code === '' ? t('Enter a code to save this discount.') : undefined} error={error('code')}>
                                <Input id={`promo-${index}-code`} value={promo.code} maxLength={40} onChange={(e) => updatePromo(index, { code: e.target.value.toUpperCase().replace(/[^A-Z0-9_-]/g, '') })} placeholder="EARLY10" />
                            </Field>
                            <Field label={t('Discount')} htmlFor={`promo-${index}-type`}>
                                <NativeSelect id={`promo-${index}-type`} value={promo.discount_type} onChange={(e) => updatePromo(index, { discount_type: e.target.value as PromoCodeForm['discount_type'], discount_value: e.target.value === 'percent' ? 1000 : 10000 })}>
                                    <option value="percent">{t('Percent off')}</option>
                                    <option value="fixed">{t('Taka off')}</option>
                                </NativeSelect>
                            </Field>
                            <Field label={promo.discount_type === 'percent' ? t('Percent') : t('Amount (৳)')} htmlFor={`promo-${index}-value`} error={error('discount_value')}>
                                <Input
                                    id={`promo-${index}-value`}
                                    key={promo.discount_type}
                                    type="number"
                                    min={1}
                                    max={promo.discount_type === 'percent' ? 100 : undefined}
                                    defaultValue={promo.discount_type === 'percent' ? promo.discount_value / 100 : paisaToTaka(promo.discount_value)}
                                    onChange={(e) => updatePromo(index, { discount_value: takaToPaisa(e.target.value) })}
                                />
                            </Field>
                            <Field label={t('Max uses')} htmlFor={`promo-${index}-uses`} hint={promo.uses ? t(':count used', { count: promo.uses }) : undefined} error={error('max_uses')}>
                                <Input id={`promo-${index}-uses`} type="number" min={1} value={promo.max_uses ?? ''} placeholder={t('Unlimited')} onChange={(e) => updatePromo(index, { max_uses: e.target.value ? Number(e.target.value) : null })} />
                            </Field>
                            <Button type="button" variant="ghost" size="icon" className="sm:mt-6" onClick={() => setData('promo_codes', data.promo_codes.filter((_, i) => i !== index))} aria-label={t('Remove code')}>
                                <Trash2 />
                            </Button>
                        </div>
                    );
                })}
            </SectionCard>

            {event.has_sales && <Badge variant="warning" className="w-fit whitespace-normal">{t('Tickets have been sold: prices of sold ticket types are locked.')}</Badge>}

            <StepFooter step="tickets" ulid={event.ulid} status={status} />
        </fieldset>
    );
}
