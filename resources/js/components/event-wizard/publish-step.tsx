import { Link, router } from '@inertiajs/react';
import { AlertTriangle, CalendarDays, Check, Circle, Globe, MapPin, Rocket } from 'lucide-react';
import { useState } from 'react';
import { EventPoster } from '@/components/event-card';
import { Button } from '@/components/ui/button';
import { Badge, Card } from '@/components/ui/primitives';
import { useTrans } from '@/hooks/use-trans';
import { formatLongDate, formatTime } from '@/lib/dates';
import type { EditorEvent, EditorProps } from '@/lib/events';
import { formatMoney } from '@/lib/money';
import { SectionCard, StepFooter } from './shared';

/** How the event page will look to buyers (all-in prices). */
function BuyerPreview({ event, venues, categories }: EditorProps & { event: EditorEvent }) {
    const { t, locale } = useTrans();
    const venue = venues.find((item) => item.id === event.venue_id);
    const category = categories.find((item) => item.id === event.category_id);

    return (
        <Card className="overflow-hidden">
            <div className="aspect-video bg-muted">{event.cover_url ? <img src={event.cover_url} alt="" className="size-full object-cover" /> : <EventPoster title={event.title} hue={category?.hue} size="lg" className="size-full" />}</div>
            <div className="grid gap-4 p-5 sm:p-6">
                {category && <Badge variant="secondary" className="justify-self-start">{category.name}</Badge>}
                <h2 className="text-2xl font-bold">{event.title}</h2>
                <div className="grid gap-2 text-sm text-muted-foreground">
                    {event.starts_at && (
                        <p className="flex items-center gap-2">
                            <CalendarDays className="size-4" />
                            {formatLongDate(`${event.starts_at}:00+06:00`, locale)}, {formatTime(`${event.starts_at}:00+06:00`, locale)}
                        </p>
                    )}
                    <p className="flex items-center gap-2">
                        {event.is_online ? <Globe className="size-4" /> : <MapPin className="size-4" />}
                        {event.is_online ? t('Online') : venue ? `${venue.name}, ${venue.address}` : t('Venue to be announced')}
                    </p>
                </div>
                {event.summary && <p className="font-medium">{event.summary}</p>}
                {event.description && <div className="rich-text" dangerouslySetInnerHTML={{ __html: event.description }} />}
                <div className="grid gap-2">
                    <h3 className="font-semibold">{t('Seats')}</h3>
                    {event.ticket_types
                        .filter((ticket) => !ticket.is_hidden && ticket.quantity > 0)
                        .map((ticket, index) => (
                            <div key={ticket.id ?? index} className="flex items-center justify-between gap-4 rounded-lg border p-3">
                                <div>
                                    <p className="font-medium">{ticket.name}</p>
                                    <p className="text-sm text-muted-foreground">
                                        {t(':count seats', { count: ticket.quantity.toLocaleString() })}
                                        {ticket.description && ` · ${ticket.description}`}
                                    </p>
                                </div>
                                <p className="font-semibold tabular-nums">{ticket.price === 0 ? t('Free') : formatMoney(ticket.buyer_price ?? ticket.price, { locale })}</p>
                            </div>
                        ))}
                    <p className="text-xs text-muted-foreground">{t('Prices include all fees.')}</p>
                </div>
            </div>
        </Card>
    );
}

/**
 * Show the organizer what buyers will see and which steps still need attention before
 * publishing.
 */
export function PublishStep(props: EditorProps & { event: EditorEvent }) {
    const { event, checklist, canManage = true } = props;
    const { t } = useTrans();
    const [busy, setBusy] = useState(false);
    const ready = checklist.every((item) => item.done);

    const post = (name: string) => {
        setBusy(true);
        router.post(route(name, event.ulid), {}, { onFinish: () => setBusy(false) });
    };

    return (
        <div className="grid min-w-0 grid-cols-1 gap-6 lg:grid-cols-[1fr_22rem] lg:items-start">
            <div className="grid min-w-0 gap-3">
                <p className="text-sm text-muted-foreground">{t('Preview: this is what buyers will see.')}</p>
                <BuyerPreview {...props} />
            </div>
            <aside className="grid gap-4 lg:sticky lg:top-20">
                {event.review_notes && event.status === 'draft' && (
                    <Card className="flex gap-3 border-warning bg-warning/10 p-4 text-sm">
                        <AlertTriangle className="size-5 shrink-0" />
                        <div>
                            <p className="font-semibold">{t('Changes requested by our team')}</p>
                            <p className="mt-1">{event.review_notes}</p>
                        </div>
                    </Card>
                )}
                <SectionCard title={t('Ready to publish?')}>
                    <ul className="grid gap-2 text-sm">
                        {checklist.map((item) => (
                            <li key={item.key} className="flex items-start gap-2">
                                {item.done ? <Check className="mt-0.5 size-4 text-success" /> : <Circle className="mt-0.5 size-4 text-muted-foreground" />}
                                {item.done ? (
                                    <span>{t(item.label)}</span>
                                ) : (
                                    <Link href={route('organizer.events.edit', [event.ulid, item.step])} className="text-primary underline-offset-2 hover:underline">
                                        {t(item.label)}
                                    </Link>
                                )}
                            </li>
                        ))}
                    </ul>
                    {canManage && event.status === 'draft' && (
                        <Button type="button" size="lg" onClick={() => post('organizer.events.publish')} disabled={!ready || busy}>
                            <Rocket /> {t('Publish event')}
                        </Button>
                    )}
                    {event.status === 'in_review' && (
                        <div className="grid gap-3 text-sm">
                            <p>{t('We are reviewing this event, usually within a few hours. It goes live automatically once approved.')}</p>
                            {canManage && (
                                <Button type="button" variant="outline" onClick={() => post('organizer.events.withdraw')} disabled={busy}>
                                    {t('Withdraw and keep editing')}
                                </Button>
                            )}
                        </div>
                    )}
                    {event.status === 'published' && <p className="text-sm text-success">{t('This event is live. Changes you make are saved straight away.')}</p>}
                </SectionCard>
            </aside>
            <div className="lg:col-span-2">
                <StepFooter step="publish" ulid={event.ulid} />
            </div>
        </div>
    );
}
