import { Head, Link, router } from '@inertiajs/react';
import { CheckCircle2, Clock, Loader2, ShieldCheck, Users } from 'lucide-react';
import { useCallback, useEffect, useRef, useState, type ReactNode } from 'react';
import { TurnstileWidget } from '@/components/turnstile-widget';
import { buttonVariants } from '@/components/ui/button';
import { CountdownTimer } from '@/components/ui/controls';
import { Card } from '@/components/ui/primitives';
import { useTrans } from '@/hooks/use-trans';
import PublicLayout from '@/layouts/public-layout';
import { formatEventDate, formatTime } from '@/lib/dates';

type QueueState = 'waiting' | 'queued' | 'admitted' | 'expired';

interface QueueStatus {
    state: QueueState;
    opens_at: string;
    position: number | null;
    ahead: number | null;
    wait_minutes: number | null;
    expires_at: string | null;
}

interface Props {
    event: { slug: string; title: string; starts_at: string };
    queueOpensAt: string;
    salesOpenAt: string;
    isActive: boolean;
    status: QueueStatus | null;
    admissionMinutes: number;
    turnstileSiteKey: string | null;
}

const POLL_MS = 5000;

/**
 * Join the waiting room and check the buyer's place until the event admits them.
 */
export default function QueueShow({ event, queueOpensAt, salesOpenAt, isActive, status: initialStatus, admissionMinutes, turnstileSiteKey }: Props) {
    const { t, locale } = useTrans();
    const [status, setStatus] = useState<QueueStatus | null>(initialStatus);
    const [joining, setJoining] = useState(false);
    const [error, setError] = useState<string | null>(null);
    const joinedOnce = useRef(false);

    useEffect(() => setStatus(initialStatus), [initialStatus]);

    /**
     * Allow only one join request while the queue page is open. Clear the guard after a
     * validation error so the buyer can retry.
     */
    const join = useCallback(
        (token: string | null) => {
            if (joinedOnce.current) {
                return;
            }

            joinedOnce.current = true;
            setJoining(true);
            router.post(route('events.queue.join', event.slug), token ? { 'cf-turnstile-response': token } : {}, {
                preserveScroll: true,
                onError: (errors) => {
                    joinedOnce.current = false;
                    setError(Object.values(errors)[0] ?? t('Something went wrong. Please try again.'));
                },
                onFinish: () => setJoining(false),
            });
        },
        [event.slug, t],
    );

    // Without a bot check there is nothing to wait for: join straight away.
    useEffect(() => {
        if (isActive && status === null && turnstileSiteKey === null) {
            join(null);
        }
    }, [isActive, status, turnstileSiteKey, join]);

    // Ask where we stand every few seconds until it is our turn.
    useEffect(() => {
        if (status === null || status.state === 'admitted' || status.state === 'expired') {
            return;
        }

        const id = window.setInterval(async () => {
            const response = await fetch(route('events.queue.status', event.slug), { headers: { Accept: 'application/json' } });

            if (response.ok) {
                setStatus((await response.json()) as QueueStatus);
            } else if (response.status === 404) {
                router.reload();
            }
        }, POLL_MS);

        return () => window.clearInterval(id);
    }, [status, event.slug]);

    // The page opened before the queue did: reload when it opens.
    useEffect(() => {
        if (isActive) {
            return;
        }

        const wait = new Date(queueOpensAt).getTime() - Date.now();

        if (wait > 0 && wait < 24 * 60 * 60 * 1000) {
            const id = window.setTimeout(() => router.reload(), wait + 1000);

            return () => window.clearTimeout(id);
        }
    }, [isActive, queueOpensAt]);

    const secondsLeft = (iso: string | null) => (iso ? Math.max(0, Math.round((new Date(iso).getTime() - Date.now()) / 1000)) : 0);

    let body: ReactNode;

    if (!isActive && status === null) {
        body = (
            <Panel icon={<Clock className="size-6" />} title={t('The queue is not open yet')}>
                <p>{t('The queue opens at :time on :date, 30 minutes before sales start. Keep this page open and it will let you in.', { time: formatTime(queueOpensAt, locale), date: formatEventDate(queueOpensAt, locale) })}</p>
            </Panel>
        );
    } else if (status === null) {
        body = (
            <Panel icon={<ShieldCheck className="size-6" />} title={t('Joining the queue')}>
                <p>{t('A quick check that you are a person, then you are in.')}</p>
                {turnstileSiteKey && <TurnstileWidget siteKey={turnstileSiteKey} onToken={(token) => token && join(token)} />}
                {joining && <Loader2 className="mx-auto size-5 animate-spin text-muted-foreground" aria-label={t('Loading')} />}
                {error && (
                    <p role="alert" className="text-destructive">
                        {error}
                    </p>
                )}
            </Panel>
        );
    } else if (status.state === 'waiting') {
        body = (
            <Panel icon={<Users className="size-6" />} title={t("You're in the queue")}>
                <p>{t('Sales open at :time. Everyone who is here before then gets a random place, so there is no need to refresh.', { time: formatTime(salesOpenAt, locale) })}</p>
                <p className="text-muted-foreground">{t('Keep this page open. It updates by itself.')}</p>
            </Panel>
        );
    } else if (status.state === 'queued') {
        body = (
            <Panel icon={<Users className="size-6" />} title={t('Your place in the queue')}>
                <p className="text-5xl font-bold tabular-nums" aria-live="polite">
                    {status.ahead === 0 ? t('Next') : status.ahead?.toLocaleString(locale === 'bn' ? 'bn-BD' : 'en-IN')}
                </p>
                <p>{status.ahead === 0 ? t('You are next in line.') : t('people ahead of you')}</p>
                <p className="text-muted-foreground">{t('About :minutes min to go. Keep this page open; it updates by itself.', { minutes: status.wait_minutes ?? 1 })}</p>
            </Panel>
        );
    } else if (status.state === 'admitted') {
        body = (
            <Panel icon={<CheckCircle2 className="size-6 text-success" />} title={t("It's your turn")}>
                <p>
                    {t('You have :minutes minutes to choose your tickets.', { minutes: admissionMinutes })} <CountdownTimer seconds={secondsLeft(status.expires_at)} onExpire={() => router.reload()} />
                </p>
                <Link href={route('events.show', event.slug)} className={buttonVariants({ size: 'lg' })}>
                    {t('Choose tickets')}
                </Link>
            </Panel>
        );
    } else {
        body = (
            <Panel icon={<Clock className="size-6" />} title={t('Your turn ran out')}>
                <p>{t('You did not choose tickets in time. You can join the back of the queue again.')}</p>
                <button type="button" className={buttonVariants({ size: 'lg' })} onClick={() => join(null)} disabled={joining}>
                    {t('Join again')}
                </button>
            </Panel>
        );
    }

    return (
        <>
            <Head title={t('Queue for :event', { event: event.title })} />
            <div className="mx-auto max-w-xl px-4 py-10 sm:py-16">
                <p className="text-sm font-medium text-muted-foreground">{t('Waiting room')}</p>
                <h1 className="mt-1 text-2xl font-bold tracking-tight text-balance sm:text-3xl">{event.title}</h1>
                <p className="mt-1 text-sm text-muted-foreground">{formatEventDate(event.starts_at, locale)}</p>
                <div className="mt-8">{body}</div>
            </div>
        </>
    );
}

function Panel({ icon, title, children }: { icon: ReactNode; title: string; children: ReactNode }) {
    return (
        <Card className="grid justify-items-center gap-4 p-8 text-center text-sm">
            <span className="grid size-12 place-items-center rounded-full bg-primary/10 text-primary">{icon}</span>
            <h2 className="text-lg font-semibold">{title}</h2>
            {children}
        </Card>
    );
}

QueueShow.layout = (page: ReactNode) => <PublicLayout>{page}</PublicLayout>;
