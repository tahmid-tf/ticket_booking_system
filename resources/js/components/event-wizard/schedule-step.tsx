import { useForm } from '@inertiajs/react';
import { Globe, MapPin, Plus, Trash2 } from 'lucide-react';
import { useMemo } from 'react';
import { Button } from '@/components/ui/button';
import { Field, Input, NativeSelect } from '@/components/ui/input';
import { useAutosave } from '@/hooks/use-autosave';
import { useTrans } from '@/hooks/use-trans';
import { fieldError, type EditorEvent, type EditorProps, type SessionForm, type VenueOption } from '@/lib/events';
import { cn } from '@/lib/utils';
import { MapLink, type MapLocation } from './map-link';
import { CheckboxRow, InlineError, SectionCard, StepFooter } from './shared';

type ScheduleForm = {
    is_online: boolean;
    venue_id: number | null;
    venue_name: string;
    address: string;
    city_id: number | null;
    latitude: number | null;
    longitude: number | null;
    map_place: string | null;
    map_url: string | null;
    starts_at: string;
    ends_at: string;
    doors_at: string;
    sessions: SessionForm[];
};

export function ScheduleStep({ event, venues, cities, canManage = true }: EditorProps & { event: EditorEvent }) {
    const { t } = useTrans();
    const saved = venues.find((item) => item.id === event.venue_id);
    const form = useForm<ScheduleForm>({
        is_online: event.is_online,
        venue_id: event.venue_id,
        venue_name: saved?.name ?? '',
        address: saved?.address ?? '',
        city_id: saved?.city_id ?? event.city_id,
        latitude: saved?.latitude ?? null,
        longitude: saved?.longitude ?? null,
        map_place: saved?.map_place ?? null,
        map_url: saved?.map_url ?? null,
        starts_at: event.starts_at ?? '',
        ends_at: event.ends_at ?? '',
        doors_at: event.doors_at ?? '',
        sessions: event.sessions,
    });
    const { status } = useAutosave(form, route('organizer.events.schedule', event.ulid), { enabled: canManage });
    const { data, setData, errors } = form;
    const multiDay = data.sessions.length > 0;

    const { latitude, longitude, map_place, map_url } = data;
    const mapLocation = latitude !== null && longitude !== null ? { latitude, longitude, map_place, map_url } : null;
    const hasSeatMap = venues.some((item) => item.id === data.venue_id && item.seat_maps.length > 0);
    const cityName = (id: number) => cities.find((item) => item.id === id)?.name ?? '';
    const written = [data.venue_name.trim() !== '', data.address.trim() !== '', data.city_id !== null];
    const incomplete = (written.slice(0, 2).some(Boolean) || mapLocation !== null) && !written.every(Boolean);

    // The organizer's own places first; shared venues once they start typing a name.
    const suggestions = useMemo(() => {
        const needle = data.venue_name.trim().toLowerCase();

        if (data.venue_id !== null || (needle !== '' && data.address.trim() !== '')) {
            return [];
        }

        return venues.filter((item) => (needle === '' ? item.is_own : `${item.name} ${item.address}`.toLowerCase().includes(needle))).slice(0, 5);
    }, [venues, data.venue_id, data.venue_name, data.address]);

    /** Typing over a saved place turns it into a written address. */
    const writePlace = (patch: Partial<ScheduleForm>) => setData((current) => ({ ...current, venue_id: null, ...patch }));

    const choosePlace = (place: VenueOption) => {
        setData((current) => ({
            ...current,
            venue_id: place.id,
            venue_name: place.name,
            address: place.address,
            city_id: place.city_id,
            latitude: place.latitude,
            longitude: place.longitude,
            map_place: place.map_place,
            map_url: place.map_url,
        }));
    };

    /** The place on the map also names the venue while that is still empty. */
    const changeMapLocation = (location: MapLocation | null) =>
        setData((current) => ({
            ...current,
            venue_id: null,
            venue_name: current.venue_name.trim() || location?.map_place?.split(',')[0].slice(0, 120) || '',
            latitude: location?.latitude ?? null,
            longitude: location?.longitude ?? null,
            map_place: location?.map_place ?? null,
            map_url: location?.map_url ?? null,
        }));

    const toggleMultiDay = (enabled: boolean) => {
        setData('sessions', enabled ? [{ name: t('Day 1'), starts_at: data.starts_at, ends_at: data.ends_at || null }, { name: t('Day 2'), starts_at: '', ends_at: null }] : []);
    };

    const updateSession = (index: number, patch: Partial<SessionForm>) => setData('sessions', data.sessions.map((session, i) => (i === index ? { ...session, ...patch } : session)));

    return (
        <fieldset disabled={!canManage} className="grid min-w-0 grid-cols-1 gap-6">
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
                    <div className="grid min-w-0 grid-cols-1 gap-5">
                        <Field label={t('Venue name')} htmlFor="venue_name" error={errors.venue_name}>
                            <Input id="venue_name" value={data.venue_name} onChange={(e) => writePlace({ venue_name: e.target.value })} maxLength={120} placeholder={t('e.g. Army Stadium')} autoComplete="off" />
                        </Field>
                        {suggestions.length > 0 && (
                            <div className="grid gap-1 rounded-lg border p-2">
                                <p className="px-2 pt-1 text-xs font-medium text-muted-foreground">{t('Or choose a saved place')}</p>
                                <ul aria-label={t('Saved places')}>
                                    {suggestions.map((item) => (
                                        <li key={item.id}>
                                            <button type="button" onClick={() => choosePlace(item)} className="flex w-full items-start gap-3 rounded-lg p-2 text-left hover:bg-muted">
                                                <MapPin className="mt-0.5 size-4 shrink-0 text-muted-foreground" />
                                                <span className="min-w-0">
                                                    <span className="block text-sm font-medium">{item.name}</span>
                                                    <span className="block text-xs text-muted-foreground">
                                                        {item.address}, {cityName(item.city_id)}
                                                        {item.seat_maps.length > 0 ? ` · ${t('Seat map available')}` : ''}
                                                    </span>
                                                </span>
                                            </button>
                                        </li>
                                    ))}
                                </ul>
                            </div>
                        )}
                        <div className="grid items-start gap-5 sm:grid-cols-[2fr_1fr]">
                            <Field label={t('Address')} htmlFor="address" error={errors.address}>
                                <Input id="address" value={data.address} onChange={(e) => writePlace({ address: e.target.value })} maxLength={255} placeholder={t('House, road, area')} autoComplete="off" />
                            </Field>
                            <Field label={t('City')} htmlFor="city_id" error={errors.city_id}>
                                <NativeSelect id="city_id" value={data.city_id ?? ''} onChange={(e) => writePlace({ city_id: e.target.value ? Number(e.target.value) : null })}>
                                    <option value="">{t('Choose a city')}</option>
                                    {cities.map((item) => (
                                        <option key={item.id} value={item.id}>
                                            {item.name}
                                        </option>
                                    ))}
                                </NativeSelect>
                            </Field>
                        </div>
                        {incomplete && <p className="text-sm text-muted-foreground">{t('Fill in the venue name, address and city to save the location.')}</p>}
                        <MapLink value={mapLocation} onChange={changeMapLocation} error={errors.latitude ?? errors.longitude ?? errors.map_place ?? errors.map_url} readOnly={!canManage} />
                        {hasSeatMap && <p className="text-sm text-muted-foreground">{t('Changing the map link saves your own copy of this place, without its seat map.')}</p>}
                        <InlineError message={errors.venue_id} />
                    </div>
                )}
            </SectionCard>

            <StepFooter step="schedule" ulid={event.ulid} status={incomplete && !data.is_online && status === 'saved' ? 'idle' : status} />
        </fieldset>
    );
}

