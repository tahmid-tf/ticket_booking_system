import { useForm, usePage } from '@inertiajs/react';
import { Globe, MapPin, Plus, Search, Trash2 } from 'lucide-react';
import { useMemo, useState } from 'react';
import { Button } from '@/components/ui/button';
import { Field, Input, NativeSelect } from '@/components/ui/input';
import { Dialog, DialogContent } from '@/components/ui/overlay';
import { useAutosave } from '@/hooks/use-autosave';
import { useTrans } from '@/hooks/use-trans';
import { fieldError, type EditorEvent, type EditorProps, type SessionForm, type VenueOption } from '@/lib/events';
import { cn } from '@/lib/utils';
import { CheckboxRow, ClientMap, InlineError, SectionCard, StepFooter } from './shared';

const DHAKA = { lat: 23.8103, lng: 90.4125 };

type ScheduleForm = {
    is_online: boolean;
    venue_id: number | null;
    starts_at: string;
    ends_at: string;
    doors_at: string;
    sessions: SessionForm[];
};

function NewVenueDialog({ open, onOpenChange, onCreated }: { open: boolean; onOpenChange: (open: boolean) => void; onCreated: (venue: VenueOption) => void }) {
    const { t } = useTrans();
    const { cities, venues } = usePage<EditorProps & Record<string, unknown>>().props;
    const form = useForm({ name: '', address: '', city_id: cities[0]?.id ?? '', capacity: '', latitude: null as number | null, longitude: null as number | null });
    const city = cities.find((item) => item.id === Number(form.data.city_id));
    const center = city?.latitude && city.longitude ? { lat: city.latitude, lng: city.longitude } : DHAKA;

    const submit = () => {
        const before = new Set(venues.map((venue) => venue.id));

        form.post(route('organizer.venues.store'), {
            preserveScroll: true,
            preserveState: true,
            only: ['venues', 'flash', 'errors'],
            onSuccess: (page) => {
                const created = (page.props.venues as VenueOption[]).find((venue) => !before.has(venue.id));
                form.reset();
                onOpenChange(false);

                if (created) {
                    onCreated(created);
                }
            },
        });
    };

    return (
        <Dialog open={open} onOpenChange={onOpenChange}>
            <DialogContent title={t('Add a venue')} description={t('Saved to your venues so you can reuse it.')} className="max-w-xl">
                <div className="grid gap-4">
                    <Field label={t('Venue name')} htmlFor="venue-name" error={form.errors.name}>
                        <Input id="venue-name" value={form.data.name} onChange={(e) => form.setData('name', e.target.value)} />
                    </Field>
                    <Field label={t('Address')} htmlFor="venue-address" error={form.errors.address}>
                        <Input id="venue-address" value={form.data.address} onChange={(e) => form.setData('address', e.target.value)} placeholder={t('Road, area')} />
                    </Field>
                    <div className="grid gap-4 sm:grid-cols-2">
                        <Field label={t('City')} htmlFor="venue-city" error={form.errors.city_id}>
                            <NativeSelect id="venue-city" value={form.data.city_id} onChange={(e) => form.setData('city_id', Number(e.target.value))}>
                                {cities.map((item) => (
                                    <option key={item.id} value={item.id}>
                                        {item.name}
                                    </option>
                                ))}
                            </NativeSelect>
                        </Field>
                        <Field label={t('Capacity (optional)')} htmlFor="venue-capacity" error={form.errors.capacity}>
                            <Input id="venue-capacity" type="number" min={1} value={form.data.capacity} onChange={(e) => form.setData('capacity', e.target.value)} />
                        </Field>
                    </div>
                    <div className="grid gap-2">
                        <p className="text-sm font-medium">{t('Pin on the map')}</p>
                        <p className="text-sm text-muted-foreground">{t('Click the map where the entrance is.')}</p>
                        <ClientMap
                            center={center}
                            pin={form.data.latitude !== null && form.data.longitude !== null ? { lat: form.data.latitude, lng: form.data.longitude } : null}
                            onPick={({ lat, lng }) => form.setData((data) => ({ ...data, latitude: lat, longitude: lng }))}
                            className="h-64 rounded-lg border"
                        />
                        <InlineError message={form.errors.latitude ?? form.errors.longitude} />
                    </div>
                    <div className="flex justify-end gap-2">
                        <Button type="button" variant="outline" onClick={() => onOpenChange(false)}>
                            {t('Cancel')}
                        </Button>
                        <Button type="button" onClick={submit} disabled={form.processing}>
                            {t('Save venue')}
                        </Button>
                    </div>
                </div>
            </DialogContent>
        </Dialog>
    );
}

export function ScheduleStep({ event, venues, cities, canManage = true }: EditorProps & { event: EditorEvent }) {
    const { t } = useTrans();
    const form = useForm<ScheduleForm>({
        is_online: event.is_online,
        venue_id: event.venue_id,
        starts_at: event.starts_at ?? '',
        ends_at: event.ends_at ?? '',
        doors_at: event.doors_at ?? '',
        sessions: event.sessions,
    });
    const { status } = useAutosave(form, route('organizer.events.schedule', event.ulid), { enabled: canManage });
    const { data, setData, errors } = form;
    const [query, setQuery] = useState('');
    const [adding, setAdding] = useState(false);
    const multiDay = data.sessions.length > 0;

    const venue = venues.find((item) => item.id === data.venue_id) ?? null;
    const matches = useMemo(() => {
        const needle = query.trim().toLowerCase();

        return venues.filter((item) => !needle || `${item.name} ${item.address}`.toLowerCase().includes(needle)).slice(0, 8);
    }, [venues, query]);
    const cityName = (id: number) => cities.find((city) => city.id === id)?.name ?? '';

    const toggleMultiDay = (enabled: boolean) => {
        setData('sessions', enabled ? [{ name: t('Day 1'), starts_at: data.starts_at, ends_at: data.ends_at || null }, { name: t('Day 2'), starts_at: '', ends_at: null }] : []);
    };

    const updateSession = (index: number, patch: Partial<SessionForm>) => setData('sessions', data.sessions.map((session, i) => (i === index ? { ...session, ...patch } : session)));

    return (
        <fieldset disabled={!canManage} className="grid min-w-0 gap-6">
            <SectionCard title={t('When')} description={t('Times are Bangladesh time (GMT+6).')}>
                <CheckboxRow checked={multiDay} onChange={toggleMultiDay} label={t('This event runs over several days or sessions')} hint={t('One ticket covers all sessions unless you create a ticket per day.')} />
                {!multiDay ? (
                    <div className="grid gap-5 sm:grid-cols-3">
                        <Field label={t('Starts')} htmlFor="starts_at" error={errors.starts_at}>
                            <Input id="starts_at" type="datetime-local" value={data.starts_at} onChange={(e) => setData('starts_at', e.target.value)} />
                        </Field>
                        <Field label={t('Ends')} htmlFor="ends_at" error={errors.ends_at}>
                            <Input id="ends_at" type="datetime-local" value={data.ends_at} min={data.starts_at || undefined} onChange={(e) => setData('ends_at', e.target.value)} />
                        </Field>
                        <Field label={t('Doors open (optional)')} htmlFor="doors_at" error={errors.doors_at}>
                            <Input id="doors_at" type="datetime-local" value={data.doors_at} max={data.starts_at || undefined} onChange={(e) => setData('doors_at', e.target.value)} />
                        </Field>
                    </div>
                ) : (
                    <div className="grid gap-3">
                        {data.sessions.map((session, index) => (
                            <div key={index} className="grid items-end gap-3 rounded-lg border p-3 sm:grid-cols-[1fr_1fr_1fr_auto]">
                                <Field label={t('Name')} htmlFor={`session-${index}-name`}>
                                    <Input id={`session-${index}-name`} value={session.name ?? ''} onChange={(e) => updateSession(index, { name: e.target.value })} />
                                </Field>
                                <Field label={t('Starts')} htmlFor={`session-${index}-start`} error={fieldError(errors, `sessions.${index}.starts_at`)}>
                                    <Input id={`session-${index}-start`} type="datetime-local" value={session.starts_at} onChange={(e) => updateSession(index, { starts_at: e.target.value })} />
                                </Field>
                                <Field label={t('Ends')} htmlFor={`session-${index}-end`} error={fieldError(errors, `sessions.${index}.ends_at`)}>
                                    <Input id={`session-${index}-end`} type="datetime-local" value={session.ends_at ?? ''} onChange={(e) => updateSession(index, { ends_at: e.target.value || null })} />
                                </Field>
                                <Button type="button" variant="ghost" size="icon" onClick={() => setData('sessions', data.sessions.filter((_, i) => i !== index))} disabled={data.sessions.length <= 2} aria-label={t('Remove session')}>
                                    <Trash2 />
                                </Button>
                            </div>
                        ))}
                        <Button type="button" variant="outline" className="justify-self-start" onClick={() => setData('sessions', [...data.sessions, { name: t('Day :number', { number: data.sessions.length + 1 }), starts_at: '', ends_at: null }])} disabled={data.sessions.length >= 31}>
                            <Plus /> {t('Add session')}
                        </Button>
                    </div>
                )}
            </SectionCard>

            <SectionCard title={t('Where')}>
                <div className="grid grid-cols-2 gap-3" role="radiogroup" aria-label={t('Location type')}>
                    {[
                        { online: false, icon: MapPin, label: t('At a venue') },
                        { online: true, icon: Globe, label: t('Online') },
                    ].map(({ online, icon: Icon, label }) => (
                        <button
                            key={label}
                            type="button"
                            role="radio"
                            aria-checked={data.is_online === online}
                            onClick={() => setData('is_online', online)}
                            className={cn('flex items-center gap-3 rounded-lg border p-4 text-left text-sm font-medium', data.is_online === online && 'border-primary bg-primary/5 ring-1 ring-primary')}
                        >
                            <Icon className="size-5 text-primary" /> {label}
                        </button>
                    ))}
                </div>

                {data.is_online ? (
                    <p className="text-sm text-muted-foreground">{t('Buyers get the joining link with their ticket. You can add it before the event from the attendee tools.')}</p>
                ) : (
                    <div className="grid gap-4">
                        {venue ? (
                            <div className="grid gap-3 rounded-lg border p-4">
                                <div className="flex items-start justify-between gap-3">
                                    <div>
                                        <p className="font-semibold">{venue.name}</p>
                                        <p className="text-sm text-muted-foreground">
                                            {venue.address}, {cityName(venue.city_id)}
                                            {venue.capacity ? ` · ${t('Capacity :count', { count: venue.capacity.toLocaleString() })}` : ''}
                                        </p>
                                    </div>
                                    <Button type="button" variant="outline" size="sm" onClick={() => setData('venue_id', null)}>
                                        {t('Change')}
                                    </Button>
                                </div>
                                {venue.latitude !== null && venue.longitude !== null && <ClientMap center={{ lat: venue.latitude, lng: venue.longitude }} pin={{ lat: venue.latitude, lng: venue.longitude }} className="h-56 rounded-lg" />}
                            </div>
                        ) : (
                            <div className="grid gap-3">
                                <div className="relative">
                                    <Search className="pointer-events-none absolute top-1/2 left-3 size-4 -translate-y-1/2 text-muted-foreground" />
                                    <Input value={query} onChange={(e) => setQuery(e.target.value)} placeholder={t('Search venues by name or area')} className="pl-9" aria-label={t('Search venues')} />
                                </div>
                                <ul className="grid gap-1" aria-label={t('Venues')}>
                                    {matches.map((item) => (
                                        <li key={item.id}>
                                            <button type="button" onClick={() => setData('venue_id', item.id)} className="flex w-full items-start gap-3 rounded-lg p-3 text-left hover:bg-muted">
                                                <MapPin className="mt-0.5 size-4 shrink-0 text-muted-foreground" />
                                                <span>
                                                    <span className="block text-sm font-medium">{item.name}</span>
                                                    <span className="block text-xs text-muted-foreground">
                                                        {item.address}, {cityName(item.city_id)}
                                                        {item.seat_maps.length > 0 ? ` · ${t('Seat map available')}` : ''}
                                                    </span>
                                                </span>
                                            </button>
                                        </li>
                                    ))}
                                    {matches.length === 0 && <li className="p-3 text-sm text-muted-foreground">{t('No venues match. Add it below.')}</li>}
                                </ul>
                                <Button type="button" variant="outline" className="justify-self-start" onClick={() => setAdding(true)}>
                                    <Plus /> {t('Add a new venue')}
                                </Button>
                            </div>
                        )}
                        <InlineError message={errors.venue_id} />
                    </div>
                )}
                <NewVenueDialog open={adding} onOpenChange={setAdding} onCreated={(created) => setData('venue_id', created.id)} />
            </SectionCard>

            <StepFooter step="schedule" ulid={event.ulid} status={status} />
        </fieldset>
    );
}

