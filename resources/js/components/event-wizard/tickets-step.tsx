import { Link, useForm } from '@inertiajs/react';
import { Armchair, Pencil, Plus, Trash2 } from 'lucide-react';
import { useEffect, useState } from 'react';
import { Button, buttonVariants } from '@/components/ui/button';
import { Field, Input, NativeSelect } from '@/components/ui/input';
import { Badge } from '@/components/ui/primitives';
import { useAutosave } from '@/hooks/use-autosave';
import { useTrans } from '@/hooks/use-trans';
import { fieldError, paisaToTaka, takaToPaisa, type EditorEvent, type EditorProps, type PromoCodeForm, type QuestionForm, type QuestionType, type TicketTypeForm, type TransferPolicy } from '@/lib/events';
import { formatMoney } from '@/lib/money';
import { CheckboxRow, InlineError, SectionCard, StepFooter } from './shared';

type TicketsForm = {
    seat_map_id: number | null;
    sales_start_at: string;
    sales_end_at: string;
    requires_attendee_names: boolean;
    requires_phone_otp: boolean;
    max_per_buyer: number | null;
    waiting_room: boolean;
    waiting_room_rate: number;
    requires_id_check: boolean;
    transfer_policy: TransferPolicy;
    rotating_qr: boolean;
    ticket_types: TicketTypeForm[];
    promo_codes: PromoCodeForm[];
    questions: QuestionForm[];
};

const NEW_TICKET: TicketTypeForm = {
    id: null,
    name: '',
    description: null,
    price: 0,
    quantity: 0,
    min_per_order: 1,
    max_per_order: 10,
    sales_start_at: null,
    sales_end_at: null,
    is_seated: false,
    price_zone: null,
    is_hidden: false,
};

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

export function TicketsStep({ event, venues, addons, canManage = true }: EditorProps & { event: EditorEvent }) {
    const { t, locale } = useTrans();
    const form = useForm<TicketsForm>({
        seat_map_id: event.seat_map_id,
        sales_start_at: event.sales_start_at ?? '',
        sales_end_at: event.sales_end_at ?? '',
        requires_attendee_names: event.requires_attendee_names,
        requires_phone_otp: event.requires_phone_otp,
        max_per_buyer: event.max_per_buyer,
        waiting_room: event.waiting_room,
        waiting_room_rate: event.waiting_room_rate,
        requires_id_check: event.requires_id_check,
        transfer_policy: event.transfer_policy,
        rotating_qr: event.rotating_qr,
        ticket_types: event.ticket_types.length > 0 ? event.ticket_types : [{ ...NEW_TICKET, key: rowKey(), name: t('VIP') }, { ...NEW_TICKET, key: rowKey(), name: t('Normal') }],
        promo_codes: event.promo_codes,
        questions: event.questions,
    });
    const { status } = useAutosave(form, route('organizer.events.tickets', event.ulid), {
        enabled: canManage,
        onSaved: (props) => {
            const saved = props.event as EditorEvent;
            form.setData((data) => ({
                ...data,
                ticket_types: withIds(data.ticket_types, saved.ticket_types),
                promo_codes: withIds(data.promo_codes, saved.promo_codes),
                questions: withIds(data.questions, saved.questions),
            }));
        },
    });
    const { data, setData, errors } = form;

    const waitingRoomAddon = addons.find((addon) => addon.slug === 'waiting-room') ?? null;
    const venue = venues.find((item) => item.id === event.venue_id) ?? null;
    const seatMap = venue?.seat_maps.find((map) => map.id === data.seat_map_id) ?? null;

    const updateTicket = (index: number, patch: Partial<TicketTypeForm>) => setData('ticket_types', data.ticket_types.map((row, i) => (i === index ? { ...row, ...patch } : row)));
    const updatePromo = (index: number, patch: Partial<PromoCodeForm>) => setData('promo_codes', data.promo_codes.map((row, i) => (i === index ? { ...row, ...patch } : row)));
    const updateQuestion = (index: number, patch: Partial<QuestionForm>) => setData('questions', data.questions.map((row, i) => (i === index ? { ...row, ...patch } : row)));

    const totalSeats = data.ticket_types.reduce((total, row) => total + row.quantity, 0);

    const priceHint = (ticket: TicketTypeForm) => {
        if (ticket.price === 0) {
            return ticket.quantity > 0 ? t('Free: buyers pay nothing') : undefined;
        }

        const saved = event.ticket_types.find((row) => row.id === ticket.id);

        return saved?.buyer_price !== undefined && saved.price === ticket.price && saved.buyer_price !== saved.price ? t('Buyers pay :price with the booking fee', { price: formatMoney(saved.buyer_price, { locale }) }) : undefined;
    };

    const rowHasHiddenError = (index: number) => ['description', 'min_per_order', 'max_per_order', 'sales_start_at', 'sales_end_at'].some((field) => fieldError(errors, `ticket_types.${index}.${field}`));

    // Open the optional settings when some are in use, or when one of them needs fixing.
    const [moreOpen, setMoreOpen] = useState(
        event.seat_map_id !== null || event.promo_codes.length > 0 || event.questions.length > 0 || event.max_per_buyer !== null || event.waiting_room || event.requires_id_check || event.requires_attendee_names || event.requires_phone_otp || event.rotating_qr || event.transfer_policy !== 'allowed' || event.sales_start_at !== null || event.sales_end_at !== null,
    );
    const moreHasError = Object.keys(errors).some((key) => !key.startsWith('ticket_types'));

    useEffect(() => {
        if (moreHasError) {
            setMoreOpen(true);
        }
    }, [moreHasError]);

    const chooseSeatMap = (id: number | null) => {
        const map = venue?.seat_maps.find((item) => item.id === id);

        setData((current) => {
            let ticketTypes = current.ticket_types.map((row) => (map ? row : { ...row, is_seated: false, price_zone: null }));

            // First time a map is picked: start with one seated ticket per price zone.
            if (map && current.ticket_types.every((row) => !row.is_seated && (row.quantity_sold ?? 0) === 0)) {
                ticketTypes = map.zones.map((zone) => ({ ...NEW_TICKET, key: rowKey(), name: zone.name, is_seated: true, price_zone: zone.key, quantity: zone.seats ?? 0 }));
            }

            return { ...current, seat_map_id: id, ticket_types: ticketTypes };
        });
    };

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
                                <Field label={t('Price per seat (৳)')} htmlFor={`ticket-${index}-price`} hint={priceHint(ticket)} error={error('price')}>
                                    <Input id={`ticket-${index}-price`} type="number" min={0} step="1" inputMode="decimal" placeholder="0" defaultValue={ticket.price === 0 && ticket.quantity === 0 ? '' : paisaToTaka(ticket.price)} onChange={(e) => updateTicket(index, { price: takaToPaisa(e.target.value) })} disabled={sold > 0} />
                                </Field>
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
                                    <Field label={t('Sales start')} htmlFor={`ticket-${index}-start`} error={error('sales_start_at')}>
                                        <Input id={`ticket-${index}-start`} type="datetime-local" value={ticket.sales_start_at ?? ''} onChange={(e) => updateTicket(index, { sales_start_at: e.target.value || null })} />
                                    </Field>
                                    <Field label={t('Sales end')} htmlFor={`ticket-${index}-end`} error={error('sales_end_at')}>
                                        <Input id={`ticket-${index}-end`} type="datetime-local" value={ticket.sales_end_at ?? ''} onChange={(e) => updateTicket(index, { sales_end_at: e.target.value || null })} />
                                    </Field>
                                    <CheckboxRow checked={ticket.is_hidden} onChange={(checked) => updateTicket(index, { is_hidden: checked })} label={t('Hidden')} hint={t('Only buyers with an unlocking promo code see it.')} />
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

            <details className="group/more rounded-xl border bg-card" open={moreOpen} onToggle={(e) => e.target === e.currentTarget && setMoreOpen(e.currentTarget.open)}>
                <summary className="cursor-pointer p-5 sm:px-6">
                    <span className="font-semibold">{t('More options (optional)')}</span>
                    <span className="mt-1 block text-sm text-muted-foreground">{t('Seat map, sale dates, buyer limits, promo codes and checkout questions.')}</span>
                </summary>
                <div className="grid min-w-0 grid-cols-1 gap-6 border-t p-4 sm:p-6">
                    {!event.is_online && venue && (
                        <SectionCard title={t('Seating')} description={t('General admission, or let buyers pick seats on a map.')}>
                            <div className="grid gap-3 sm:grid-cols-[1fr_auto] sm:items-end">
                                <Field label={t('Seat map')} htmlFor="seat_map" error={errors.seat_map_id}>
                                    <NativeSelect id="seat_map" value={data.seat_map_id ?? ''} onChange={(e) => chooseSeatMap(e.target.value ? Number(e.target.value) : null)}>
                                        <option value="">{t('No seat map (general admission)')}</option>
                                        {venue.seat_maps.map((map) => (
                                            <option key={map.id} value={map.id}>
                                                {map.label} · {t(':count seats', { count: map.seat_count.toLocaleString() })}
                                            </option>
                                        ))}
                                    </NativeSelect>
                                </Field>
                                {venue.is_own && (
                                    <div className="flex gap-2">
                                        {seatMap && (
                                            <Link href={route('organizer.seat-maps.edit', { venue: venue.id, seatMap: seatMap.id, return_to: event.ulid })} className={buttonVariants({ variant: 'outline' })}>
                                                <Pencil /> {t('Edit map')}
                                            </Link>
                                        )}
                                        <Link href={route('organizer.seat-maps.create', { venue: venue.id, return_to: event.ulid })} className={buttonVariants({ variant: 'outline' })}>
                                            <Armchair /> {t('Design a seat map')}
                                        </Link>
                                    </div>
                                )}
                            </div>
                            {seatMap && (
                                <div className="flex flex-wrap gap-2">
                                    {seatMap.zones.map((zone) => (
                                        <span key={zone.key} className="inline-flex items-center gap-2 rounded-full border px-3 py-1 text-xs">
                                            <span className="size-3 rounded-full" style={{ background: zone.color }} />
                                            {zone.name} · {t(':count seats', { count: zone.seats ?? 0 })}
                                        </span>
                                    ))}
                                </div>
                            )}
                            {!venue.is_own && venue.seat_maps.length === 0 && <p className="text-sm text-muted-foreground">{t('This shared venue has no seat map yet. Contact us to add one.')}</p>}
                        </SectionCard>
                    )}

                    <SectionCard title={t('Sales and buyer details')}>
                        <div className="grid gap-5 sm:grid-cols-2">
                            <Field label={t('All sales open')} htmlFor="sales_start_at" hint={t('Leave empty to open as soon as you publish.')} error={errors.sales_start_at}>
                                <Input id="sales_start_at" type="datetime-local" value={data.sales_start_at} onChange={(e) => setData('sales_start_at', e.target.value)} />
                            </Field>
                            <Field label={t('All sales close')} htmlFor="sales_end_at" hint={t('Leave empty to sell until the event starts.')} error={errors.sales_end_at}>
                                <Input id="sales_end_at" type="datetime-local" value={data.sales_end_at} onChange={(e) => setData('sales_end_at', e.target.value)} />
                            </Field>
                        </div>
                        <CheckboxRow checked={data.requires_attendee_names || data.requires_id_check} disabled={data.requires_id_check} onChange={(checked) => setData('requires_attendee_names', checked)} label={t('Name on every ticket')} hint={t('Buyers enter a name for each ticket.')} />
                        <CheckboxRow checked={data.requires_phone_otp} onChange={(checked) => setData('requires_phone_otp', checked)} label={t('Verify buyer phone numbers')} hint={t('A one-time code before payment. Recommended for high-demand events.')} />
                    </SectionCard>

                    <SectionCard title={t('Fair access')} description={t('Keep tickets with real fans when demand is high.')}>
                        <div className="grid gap-5 sm:grid-cols-2">
                            <Field label={t('Tickets per buyer')} htmlFor="max_per_buyer" hint={t('Across all their orders, matched by account, phone and email. Leave empty for no limit.')} error={errors.max_per_buyer}>
                                <Input id="max_per_buyer" type="number" min={1} max={100} value={data.max_per_buyer ?? ''} onChange={(e) => setData('max_per_buyer', e.target.value === '' ? null : Number(e.target.value))} />
                            </Field>
                            <Field label={t('Ticket transfers')} htmlFor="transfer_policy" hint={t('Transfers are always free. Turning them off makes resale harder.')} error={errors.transfer_policy}>
                                <NativeSelect id="transfer_policy" value={data.transfer_policy} onChange={(e) => setData('transfer_policy', e.target.value as TransferPolicy)}>
                                    <option value="allowed">{t('Allowed')}</option>
                                    <option value="once">{t('Once per ticket')}</option>
                                    <option value="disabled">{t('Turned off')}</option>
                                </NativeSelect>
                            </Field>
                        </div>
                        <CheckboxRow
                            checked={data.waiting_room}
                            onChange={(checked) => setData('waiting_room', checked)}
                            label={t('Waiting room')}
                            hint={
                                waitingRoomAddon && !waitingRoomAddon.included
                                    ? t('Buyers queue before sales open and get a random place, so refreshing early gives no advantage. Adds the :addon add-on (:price).', { addon: waitingRoomAddon.name, price: formatMoney(waitingRoomAddon.price, { locale }) })
                                    : t('Buyers queue before sales open and get a random place, so refreshing early gives no advantage.')
                            }
                        />
                        {data.waiting_room && (
                            <div className="max-w-xs pl-7">
                                <Field label={t('People let in per minute')} htmlFor="waiting_room_rate" hint={t('Lower this if your tickets sell out in seconds.')} error={errors.waiting_room_rate}>
                                    <Input id="waiting_room_rate" type="number" min={10} max={10000} value={data.waiting_room_rate} onChange={(e) => setData('waiting_room_rate', Number(e.target.value))} />
                                </Field>
                            </div>
                        )}
                        <CheckboxRow checked={data.requires_id_check} onChange={(checked) => setData('requires_id_check', checked)} label={t('Check ID at the gate')} hint={t('Every ticket carries a name, and scanners ask staff to match it to a photo ID.')} />
                        <CheckboxRow checked={data.rotating_qr} onChange={(checked) => setData('rotating_qr', checked)} label={t('Live QR codes')} hint={t('The QR code on the ticket changes every 30 seconds, so screenshots and printouts do not work. Buyers must open their ticket on their phone.')} />
                    </SectionCard>

                    <SectionCard
                        title={t('Promo codes')}
                        description={t('Discounts buyers enter at checkout.')}
                        action={
                            <Button type="button" variant="outline" size="sm" onClick={() => setData('promo_codes', [...data.promo_codes, { id: null, key: rowKey(), code: '', discount_type: 'percent', discount_value: 1000, max_uses: null, ends_at: null, is_active: true }])}>
                                <Plus /> {t('Add code')}
                            </Button>
                        }
                    >
                        {data.promo_codes.length === 0 && <p className="text-sm text-muted-foreground">{t('No promo codes yet.')}</p>}
                        {data.promo_codes.map((promo, index) => {
                            const error = (field: string) => fieldError(errors, `promo_codes.${index}.${field}`);

                            return (
                                <div key={promo.key ?? promo.id} className="grid items-end gap-3 rounded-lg border p-4 sm:grid-cols-[1.4fr_1fr_1fr_1fr_auto]">
                                    <Field label={t('Code')} htmlFor={`promo-${index}-code`} error={error('code')}>
                                        <Input id={`promo-${index}-code`} value={promo.code} onChange={(e) => updatePromo(index, { code: e.target.value.toUpperCase().replace(/[^A-Z0-9_-]/g, '') })} placeholder="EARLY10" />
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
                                    <Button type="button" variant="ghost" size="icon" onClick={() => setData('promo_codes', data.promo_codes.filter((_, i) => i !== index))} aria-label={t('Remove code')}>
                                        <Trash2 />
                                    </Button>
                                </div>
                            );
                        })}
                    </SectionCard>

                    <SectionCard
                        title={t('Checkout questions')}
                        description={t('Extra details to collect from buyers, e.g. T-shirt size.')}
                        action={
                            <Button type="button" variant="outline" size="sm" onClick={() => setData('questions', [...data.questions, { id: null, key: rowKey(), label: '', type: 'text', options: [], is_required: false, per_attendee: false }])} disabled={data.questions.length >= 20}>
                                <Plus /> {t('Add question')}
                            </Button>
                        }
                    >
                        {data.questions.length === 0 && <p className="text-sm text-muted-foreground">{t('Buyers only give their name, email and phone.')}</p>}
                        {data.questions.map((question, index) => {
                            const error = (field: string) => fieldError(errors, `questions.${index}.${field}`);

                            return (
                                <div key={question.key ?? question.id} className="grid grid-cols-1 gap-4 rounded-lg border p-4">
                                    <div className="grid gap-4 sm:grid-cols-[2fr_1fr_auto] sm:items-end">
                                        <Field label={t('Question')} htmlFor={`question-${index}-label`} error={error('label')}>
                                            <Input id={`question-${index}-label`} value={question.label} onChange={(e) => updateQuestion(index, { label: e.target.value })} />
                                        </Field>
                                        <Field label={t('Answer type')} htmlFor={`question-${index}-type`}>
                                            <NativeSelect id={`question-${index}-type`} value={question.type} onChange={(e) => updateQuestion(index, { type: e.target.value as QuestionType })}>
                                                <option value="text">{t('Short text')}</option>
                                                <option value="select">{t('Choose from a list')}</option>
                                                <option value="checkbox">{t('Yes / no')}</option>
                                                <option value="phone">{t('Phone number')}</option>
                                                <option value="email">{t('Email address')}</option>
                                            </NativeSelect>
                                        </Field>
                                        <Button type="button" variant="ghost" size="icon" onClick={() => setData('questions', data.questions.filter((_, i) => i !== index))} aria-label={t('Remove question')}>
                                            <Trash2 />
                                        </Button>
                                    </div>
                                    {question.type === 'select' && (
                                        <Field label={t('Options')} htmlFor={`question-${index}-options`} hint={t('Separate options with commas.')} error={error('options')}>
                                            <Input id={`question-${index}-options`} defaultValue={question.options.join(', ')} onChange={(e) => updateQuestion(index, { options: e.target.value.split(',').map((option) => option.trim()).filter(Boolean) })} />
                                        </Field>
                                    )}
                                    <div className="flex flex-wrap gap-6">
                                        <CheckboxRow checked={question.is_required} onChange={(checked) => updateQuestion(index, { is_required: checked })} label={t('Required')} />
                                        <CheckboxRow checked={question.per_attendee} onChange={(checked) => updateQuestion(index, { per_attendee: checked })} label={t('Ask for every ticket')} />
                                    </div>
                                </div>
                            );
                        })}
                    </SectionCard>
                </div>
            </details>

            {event.has_sales && <Badge variant="warning">{t('Tickets have been sold: prices of sold ticket types are locked.')}</Badge>}

            <StepFooter step="tickets" ulid={event.ulid} status={status} />
        </fieldset>
    );
}
