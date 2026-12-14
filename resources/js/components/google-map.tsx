import { useTrans } from '@/hooks/use-trans';

/** A live Google map with a pin. Needs no API key and loads only when it is about to be seen. */
export function GoogleMap({ latitude, longitude, title, className }: { latitude: number; longitude: number; title: string; className?: string }) {
    const { locale } = useTrans();

    return <iframe title={title} src={`https://www.google.com/maps?${new URLSearchParams({ q: `${latitude},${longitude}`, z: '16', hl: locale, output: 'embed' })}`} loading="lazy" className={className} />;
}
