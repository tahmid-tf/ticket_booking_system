import { Head, Link, router } from '@inertiajs/react';
import { ScanLine, Smartphone } from 'lucide-react';
import { buttonVariants, Button } from '@/components/ui/button';
import { Badge, Card, EmptyState } from '@/components/ui/primitives';
import { useConfirm } from '@/hooks/use-confirm';
import { useTrans } from '@/hooks/use-trans';
import OrganizerLayout from '@/layouts/organizer-layout';
import { formatEventDate, formatTime } from '@/lib/dates';

interface EventRow {
    ulid: string;
    title: string;
    starts_at: string;
    tickets_total: number;
    checked_in: number;
}

interface Device {
    ulid: string;
    name: string;
    registered_by: string | null;
    last_seen_at: string | null;
    revoked: boolean;
}

/**
 * Open an event's check-in dashboard or revoke access for a registered gate device.
 */
export default function CheckInIndex({ events, devices, canManage, scanUrl }: { events: EventRow[]; devices: Device[] | null; canManage: boolean; scanUrl: string | null }) {
    const { t, locale } = useTrans();
    const { confirm, confirmation } = useConfirm();

    const revoke = (device: Device) =>
        confirm({
            title: t('Revoke ":name"?', { name: device.name }),
            description: t('It stops scanning right away.'),
            action: t('Yes, revoke'),
            destructive: true,
            visit: (options) => router.delete(route('organizer.scanner-devices.revoke', device.ulid), options),
        });

    return (
        <OrganizerLayout title={t('Check-in')}>
            <Head title={t('Check-in')} />

            <div className="grid grid-cols-1 gap-6">
                {scanUrl && (
                    <Card className="flex flex-wrap items-center justify-between gap-4 p-6">
                        <div>
                            <h2 className="text-lg font-semibold">{t('Gate scanner')}</h2>
                            <p className="text-sm text-muted-foreground">{t('Open this link on each gate phone, sign in once and register it. It keeps scanning without internet.')}</p>
                            <p className="mt-2 font-mono text-sm">{scanUrl}</p>
                        </div>
                        <a href={scanUrl} className={buttonVariants()}>
                            <ScanLine /> {t('Open scanner')}
                        </a>
                    </Card>
                )}

                <section aria-labelledby="events-heading" className="grid grid-cols-1 gap-3">
                    <h2 id="events-heading" className="text-lg font-semibold">
                        {t('Events')}
                    </h2>
                    {events.length === 0 ? (
                        <EmptyState icon={<ScanLine />} title={t('No events to check in')} body={t('Published events from the last week and coming up appear here.')} />
                    ) : (
                        events.map((event) => {
                            const percent = event.tickets_total > 0 ? Math.round((event.checked_in / event.tickets_total) * 100) : 0;

                            return (
                                <Link key={event.ulid} href={route('organizer.check-in.show', event.ulid)} className="block">
                                    <Card className="flex flex-wrap items-center gap-4 p-4 transition-colors hover:bg-muted/50">
                                        <div className="min-w-0 flex-1">
                                            <p className="truncate font-semibold">{event.title}</p>
                                            <p className="text-sm text-muted-foreground">
                                                {formatEventDate(event.starts_at, locale)} · {formatTime(event.starts_at, locale)}
                                            </p>
                                        </div>
                                        <div className="w-full sm:w-48">
                                            <p className="text-sm tabular-nums sm:text-right">
                                                {t(':in of :total checked in', { in: event.checked_in.toLocaleString(), total: event.tickets_total.toLocaleString() })}
                                            </p>
                                            <div className="mt-1 h-2 overflow-hidden rounded-full bg-muted" role="progressbar" aria-valuenow={percent} aria-valuemin={0} aria-valuemax={100}>
                                                <div className="h-full bg-primary" style={{ width: `${percent}%` }} />
                                            </div>
                                        </div>
                                    </Card>
                                </Link>
                            );
                        })
                    )}
                </section>

                {devices && (
                    <section aria-labelledby="devices-heading" className="grid gap-3">
                        <h2 id="devices-heading" className="text-lg font-semibold">
                            {t('Scanner devices')}
                        </h2>
                        {devices.length === 0 ? (
                            <EmptyState icon={<Smartphone />} title={t('No scanners registered yet')} />
                        ) : (
                            <Card className="divide-y divide-border">
                                {devices.map((device) => (
                                    <div key={device.ulid} className="flex flex-wrap items-center gap-3 p-4">
                                        <Smartphone className="size-5 text-muted-foreground" aria-hidden />
                                        <div className="min-w-0 flex-1">
                                            <p className="font-medium">{device.name}</p>
                                            <p className="text-sm text-muted-foreground">
                                                {device.registered_by && t('Registered by :name', { name: device.registered_by })}
                                                {device.last_seen_at && ` · ${t('Last seen :time', { time: `${formatEventDate(device.last_seen_at, locale)} ${formatTime(device.last_seen_at, locale)}` })}`}
                                            </p>
                                        </div>
                                        {device.revoked ? (
                                            <Badge variant="destructive">{t('Revoked')}</Badge>
                                        ) : (
                                            canManage && (
                                                <Button variant="outline" size="sm" onClick={() => revoke(device)}>
                                                    {t('Revoke')}
                                                </Button>
                                            )
                                        )}
                                    </div>
                                ))}
                            </Card>
                        )}
                    </section>
                )}
            </div>
            {confirmation}
        </OrganizerLayout>
    );
}
