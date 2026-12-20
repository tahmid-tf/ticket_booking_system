import { Head, Link, useForm } from '@inertiajs/react';
import { ArrowLeft, Plus, Trash2, UserPlus } from 'lucide-react';
import { type FormEvent } from 'react';
import { Button } from '@/components/ui/button';
import { Field, Input, Label, NativeSelect } from '@/components/ui/input';
import { Card, EmptyState } from '@/components/ui/primitives';
import { useTrans } from '@/hooks/use-trans';
import OrganizerLayout from '@/layouts/organizer-layout';
import { formatEventDate } from '@/lib/dates';

interface TicketTypeOption {
    id: number;
    name: string;
    remaining: number;
}

interface EventOption {
    ulid: string;
    title: string;
    starts_at: string | null;
    ticket_types: TicketTypeOption[];
}

interface Entry {
    ticket_type_id: string;
    name: string;
    phone: string;
    email: string;
}

interface Props {
    events: EventOption[];
    selected: string | null;
    maxEntries: number;
}

const blankEntry = (ticketTypeId = ''): Entry => ({ ticket_type_id: ticketTypeId, name: '', phone: '', email: '' });

/**
 * Add guests or cash sales without charging the buyer online. Each person gets a separate
 * order.
 */
export default function CustomEntries({ events, selected, maxEntries }: Props) {
    const { t, locale } = useTrans();
    const initialEvent = events.find((event) => event.ulid === selected) ?? events[0];
    const form = useForm<{ event: string; entries: Entry[]; remarks: string }>({
        event: initialEvent?.ulid ?? '',
        entries: [blankEntry(String(initialEvent?.ticket_types[0]?.id ?? ''))],
        remarks: '',
    });
    const event = events.find((option) => option.ulid === form.data.event);
    const errors = form.errors as Record<string, string | undefined>;

    const updateEntry = (index: number, changes: Partial<Entry>) => form.setData('entries', form.data.entries.map((entry, position) => (position === index ? { ...entry, ...changes } : entry)));
    const addEntry = () => form.setData('entries', [...form.data.entries, blankEntry(form.data.entries.at(-1)?.ticket_type_id ?? String(event?.ticket_types[0]?.id ?? ''))]);
    const removeEntry = (index: number) => form.setData('entries', form.data.entries.filter((_, position) => position !== index));

    /**
     * Keep the guest details when switching events, but reset every ticket type because the
     * previous IDs belong to a different event.
     */
    const chooseEvent = (ulid: string) => {
        const firstType = String(events.find((option) => option.ulid === ulid)?.ticket_types[0]?.id ?? '');
        form.setData((data) => ({ ...data, event: ulid, entries: data.entries.map((entry) => ({ ...entry, ticket_type_id: firstType })) }));
    };

    const submit = (e: FormEvent) => {
        e.preventDefault();
        form.transform(({ entries, remarks }) => ({ entries, remarks }));
        form.post(route('organizer.orders.custom.store', form.data.event), { preserveScroll: true });
    };

    return (
        <OrganizerLayout title={t('Orders')}>
            <Head title={t('Add custom entries')} />

            <div className="mx-auto grid max-w-4xl gap-6">
                <div>
                    <Link href={route('organizer.orders.index')} className="inline-flex items-center gap-1 text-sm text-muted-foreground hover:text-foreground">
                        <ArrowLeft className="size-4" aria-hidden /> {t('All orders')}
                    </Link>
                    <h1 className="mt-1 text-2xl font-bold">{t('Add custom entries')}</h1>
                    <p className="text-sm text-muted-foreground">{t('Add guests or people who paid you directly. Each person gets their own free ticket by SMS and email, and the order shows that you added it.')}</p>
                </div>

                {events.length === 0 ? (
                    <EmptyState icon={<UserPlus />} title={t('No events to add entries to')} body={t('Custom entries can be added to published events with general admission tickets that have not ended.')} />
                ) : (
                    <form onSubmit={submit} className="grid gap-6">
                        <Card className="grid gap-4 p-5">
                            <Field label={t('Event')} htmlFor="custom-event">
                                <NativeSelect id="custom-event" value={form.data.event} onChange={(e) => chooseEvent(e.target.value)}>
                                    {events.map((option) => (
                                        <option key={option.ulid} value={option.ulid}>
                                            {option.title}
                                            {option.starts_at && ` · ${formatEventDate(option.starts_at, locale)}`}
                                        </option>
                                    ))}
                                </NativeSelect>
                            </Field>
                        </Card>

                        <Card className="grid gap-4 p-5">
                            <div className="flex items-center justify-between gap-3">
                                <h2 className="font-semibold">{t('People (:count)', { count: form.data.entries.length })}</h2>
                                <Button type="button" variant="outline" size="sm" onClick={addEntry} disabled={form.data.entries.length >= maxEntries}>
                                    <Plus /> {t('Add another')}
                                </Button>
                            </div>

                            <ol className="grid gap-4">
                                {form.data.entries.map((entry, index) => (
                                    <li key={index} className="grid gap-3 rounded-lg border p-4 sm:grid-cols-2">
                                        <div className="flex items-center justify-between sm:col-span-2">
                                            <span className="text-sm font-medium text-muted-foreground">{t('Person :number', { number: index + 1 })}</span>
                                            {form.data.entries.length > 1 && (
                                                <Button type="button" variant="ghost" size="sm" onClick={() => removeEntry(index)} aria-label={t('Remove person :number', { number: index + 1 })}>
                                                    <Trash2 />
                                                </Button>
                                            )}
                                        </div>
                                        <Field label={t('Name')} htmlFor={`entry-${index}-name`} error={errors[`entries.${index}.name`]}>
                                            <Input id={`entry-${index}-name`} required maxLength={120} value={entry.name} onChange={(e) => updateEntry(index, { name: e.target.value })} />
                                        </Field>
                                        <Field label={t('Ticket type')} htmlFor={`entry-${index}-type`} error={errors[`entries.${index}.ticket_type_id`]}>
                                            <NativeSelect id={`entry-${index}-type`} required value={entry.ticket_type_id} onChange={(e) => updateEntry(index, { ticket_type_id: e.target.value })}>
                                                {event?.ticket_types.map((type) => (
                                                    <option key={type.id} value={type.id} disabled={type.remaining === 0}>
                                                        {t(':name (:count left)', { name: type.name, count: type.remaining })}
                                                    </option>
                                                ))}
                                            </NativeSelect>
                                        </Field>
                                        <Field label={t('Phone')} htmlFor={`entry-${index}-phone`} error={errors[`entries.${index}.phone`]}>
                                            <Input id={`entry-${index}-phone`} type="tel" inputMode="tel" required placeholder="01XXXXXXXXX" value={entry.phone} onChange={(e) => updateEntry(index, { phone: e.target.value })} />
                                        </Field>
                                        <Field label={t('Email (optional)')} htmlFor={`entry-${index}-email`} error={errors[`entries.${index}.email`]}>
                                            <Input id={`entry-${index}-email`} type="email" maxLength={190} value={entry.email} onChange={(e) => updateEntry(index, { email: e.target.value })} />
                                        </Field>
                                    </li>
                                ))}
                            </ol>
                            {errors.entries && <p className="text-sm text-destructive">{errors.entries}</p>}
                        </Card>

                        <Card className="grid gap-2 p-5">
                            <Label htmlFor="custom-remarks">{t('Remarks')}</Label>
                            <textarea
                                id="custom-remarks"
                                rows={3}
                                maxLength={500}
                                placeholder={t('For example: sponsor guests, or paid ৳500 cash at the door')}
                                value={form.data.remarks}
                                onChange={(e) => form.setData('remarks', e.target.value)}
                                className="w-full rounded-lg border border-input bg-background px-3.5 py-2.5 text-base outline-none focus-visible:border-ring focus-visible:ring-3 focus-visible:ring-ring/25 sm:text-sm"
                            />
                            {errors.remarks ? <p className="text-sm text-destructive">{errors.remarks}</p> : <p className="text-sm text-muted-foreground">{t('Saved on every order in this batch. Only your team sees it.')}</p>}
                        </Card>

                        <Button type="submit" size="lg" disabled={form.processing || !event} className="justify-self-start">
                            <UserPlus /> {form.data.entries.length === 1 ? t('Add 1 entry') : t('Add :count entries', { count: form.data.entries.length })}
                        </Button>
                    </form>
                )}
            </div>
        </OrganizerLayout>
    );
}
