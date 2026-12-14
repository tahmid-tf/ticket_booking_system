import { useHttp } from '@inertiajs/react';
import { Loader2, Trash2 } from 'lucide-react';
import { useEffect, useState } from 'react';
import { Button } from '@/components/ui/button';
import { Field, Input } from '@/components/ui/input';
import { useTrans } from '@/hooks/use-trans';

export interface MapLocation {
    latitude: number;
    longitude: number;
    map_place: string | null;
    map_url: string | null;
}

interface MapLinkProps {
    value: MapLocation | null;
    onChange: (location: MapLocation | null) => void;
    /** Server errors for the saved location. */
    error?: string;
    readOnly?: boolean;
}

/**
 * Optional map location: paste a link shared from Google Maps and the place shows in a live map.
 */
export function MapLink({ value, onChange, error, readOnly = false }: MapLinkProps) {
    const { t, locale } = useTrans();
    const http = useHttp<{ url: string }, MapLocation>({ url: value?.map_url ?? '' });
    const { url } = http.data;
    const savedUrl = value?.map_url ?? '';
    const [failed, setFailed] = useState(false);

    // Follow changes from outside, such as choosing a saved place.
    useEffect(() => {
        http.cancel();
        http.clearErrors();
        http.setData('url', savedUrl);
        setFailed(false);
        // eslint-disable-next-line react-hooks/exhaustive-deps
    }, [savedUrl]);

    useEffect(() => {
        if (url.trim() === '' || url === savedUrl) {
            return;
        }

        const timer = window.setTimeout(() => {
            http.post(route('organizer.map-link'), {
                onSuccess: (location) => {
                    http.setData('url', location.map_url ?? '');
                    onChange(location);
                },
                onHttpException: () => setFailed(true),
                onNetworkError: () => setFailed(true),
            }).catch(() => {});
        }, 400);

        return () => window.clearTimeout(timer);
        // eslint-disable-next-line react-hooks/exhaustive-deps
    }, [url]);

    const changeUrl = (next: string) => {
        http.cancel();
        http.clearErrors();
        setFailed(false);
        http.setData('url', next);

        if (next.trim() === '' && value) {
            onChange(null);
        }
    };

    const message = http.errors.url ?? (failed ? t('The link could not be checked right now. Try again in a moment.') : error);

    return (
        <div className="grid min-w-0 grid-cols-1 gap-3">
            <Field label={t('Google Maps link (optional)')} htmlFor="map_url" error={message} hint={t('In Google Maps, open the place, tap Share and paste the link here.')}>
                <div className="relative">
                    <Input id="map_url" type="text" inputMode="url" value={url} onChange={(event) => changeUrl(event.target.value)} maxLength={2048} placeholder="https://maps.app.goo.gl/…" autoComplete="off" aria-invalid={Boolean(message)} className="pr-10" />
                    {http.processing && <Loader2 className="absolute top-3.5 right-3.5 size-4 animate-spin text-muted-foreground" aria-label={t('Finding the place…')} />}
                </div>
            </Field>
            {value && (
                <div className="overflow-hidden rounded-lg border">
                    <iframe
                        title={t('Map preview')}
                        src={`https://www.google.com/maps?${new URLSearchParams({ q: `${value.latitude},${value.longitude}`, z: '16', hl: locale, output: 'embed' })}`}
                        loading="lazy"
                        className="block h-56 w-full bg-muted"
                    />
                    <div className="flex items-center justify-between gap-3 border-t p-3">
                        <p className="min-w-0 text-sm font-medium break-words">{value.map_place ?? `${value.latitude}, ${value.longitude}`}</p>
                        {!readOnly && (
                            <Button type="button" variant="ghost" size="sm" className="shrink-0" onClick={() => changeUrl('')}>
                                <Trash2 /> {t('Remove')}
                            </Button>
                        )}
                    </div>
                </div>
            )}
        </div>
    );
}
