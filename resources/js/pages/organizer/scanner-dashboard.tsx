import { Head, Link, usePage } from '@inertiajs/react';
import { CalendarDays, CheckCircle2, History, MapPin, ScanLine, Ticket } from 'lucide-react';
import type { ReactNode } from 'react';
import { buttonVariants } from '@/components/ui/button';
import { Badge, Card, EmptyState, StatCard } from '@/components/ui/primitives';
import { useTrans } from '@/hooks/use-trans';
import OrganizerLayout from '@/layouts/organizer-layout';
import { formatDateRange } from '@/lib/dates';
import { cn } from '@/lib/utils';
import type { SharedProps } from '@/types';

interface GateEvent {
    ulid: string;
    title: string;
    starts_at: string;
    ends_at: string | null;
    venue: string | null;
    is_live: boolean;
    tickets_total: number;
    checked_in: number;
}

interface Stats {
    checked_in_today: number;
    scans_today: number;
}

/**
 * Show gate staff their assigned events and how many people they checked in today.
 */
export default function ScannerDashboard({ events, stats }: { events: GateEvent[]; stats: Stats }) {
    const { t, locale } = useTrans();
    const { auth } = usePage<SharedProps>().props;

    return (
        <>
            <Head title={t('Dashboard')} />

            <div className="mx-auto grid max-w-4xl gap-6">
                <div>
                    <h2 className="text-xl font-semibold">{t('Hi, :name', { name: auth.user?.name ?? '' })}</h2>
                    <p className="text-sm text-muted-foreground">{t('These are the events you are checking people in at. Open one to start scanning.')}</p>
                </div>

                <div className="grid grid-cols-2 gap-3 sm:gap-4 lg:grid-cols-3">
                    <StatCard label={t('Your events')} value={events.length.toLocaleString()} icon={<CalendarDays />} />
                    <StatCard label={t('You checked in today')} value={stats.checked_in_today.toLocaleString()} icon={<CheckCircle2 />} />
                    <StatCard label={t('Your scans today')} value={stats.scans_today.toLocaleString()} icon={<ScanLine />} />
                </div>

                <section aria-labelledby="gate-events" className="grid gap-3">
                    <h2 id="gate-events" className="text-lg font-semibold">
                        {t('Available events')}
                    </h2>

                    {events.length === 0 ? (
                        <EmptyState icon={<Ticket />} title={t('No events assigned to you')} body={t('Ask your organizer to assign you to an event. It will show up here.')} />
                    ) : (
                        events.map((event) => {
                            const percent = event.tickets_total > 0 ? Math.round((event.checked_in / event.tickets_total) * 100) : 0;

                            return (
                                <Card key={event.ulid} className="grid gap-4 p-5">
                                    <div className="flex flex-wrap items-start justify-between gap-2">
                                        <div className="min-w-0">
                                            <p className="text-lg font-semibold">{event.title}</p>
                                            <p className="mt-1 flex flex-wrap items-center gap-x-3 gap-y-1 text-sm text-muted-foreground">
                                                <span className="inline-flex items-center gap-1">
                                                    <CalendarDays className="size-3.5" aria-hidden /> {formatDateRange(event.starts_at, event.ends_at, locale)}
                                                </span>
                                                {event.venue && (
                                                    <span className="inline-flex items-center gap-1">
                                                        <MapPin className="size-3.5" aria-hidden /> {event.venue}
                                                    </span>
                                                )}
                                            </p>
                                        </div>
                                        <Badge variant={event.is_live ? 'success' : 'secondary'}>{event.is_live ? t('Happening now') : t('Upcoming')}</Badge>
                                    </div>

                                    <div className="text-sm">
                                        <p className="text-muted-foreground tabular-nums">
                                            {t(':checked of :total checked in', { checked: event.checked_in.toLocaleString(), total: event.tickets_total.toLocaleString() })}
                                        </p>
                                        <div className="mt-1.5 h-1.5 overflow-hidden rounded-full bg-muted">
                                            <div className="h-full rounded-full bg-primary" style={{ width: `${percent}%` }} />
                                        </div>
                                    </div>

                                    <div className="flex flex-wrap gap-2">
                                        <Link href={route('organizer.check-in.show', event.ulid)} className={cn(buttonVariants(), 'flex-1 sm:flex-none')}>
                                            <ScanLine /> {t('Start scanning')}
                                        </Link>
                                        <Link href={route('organizer.scans.index', { event: event.ulid })} className={cn(buttonVariants({ variant: 'outline' }), 'flex-1 sm:flex-none')}>
                                            <History /> {t('History')}
                                        </Link>
                                    </div>
                                </Card>
                            );
                        })
                    )}
                </section>
            </div>
        </>
    );
}

ScannerDashboard.layout = (page: ReactNode) => <OrganizerLayout title="Dashboard">{page}</OrganizerLayout>;
