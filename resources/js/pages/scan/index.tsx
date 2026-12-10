import { Head } from '@inertiajs/react';
import { AlertTriangle, Camera, CameraOff, CheckCircle2, Keyboard, LogOut, RefreshCw, ScanLine, Wifi, WifiOff, XCircle } from 'lucide-react';
import { useCallback, useEffect, useRef, useState, type FormEvent } from 'react';
import { Button } from '@/components/ui/button';
import { Field, Input, NativeSelect } from '@/components/ui/input';
import { useTrans } from '@/hooks/use-trans';
import { formatEventDate, formatTime } from '@/lib/dates';
import { listEvents, RevokedError, scan, sync, type Gate, type ScannerEvent, type Verdict } from '@/lib/scanner/engine';
import { allTickets, clearTickets, deleteSetting, getSetting, queuedScans, setSetting } from '@/lib/scanner/store';
import { cn } from '@/lib/utils';

type ScanPageProps = { organization: { name: string } | null };

type EventChoice = Awaited<ReturnType<typeof listEvents>>['events'][number];

const SYNC_INTERVAL_MS = 30_000;
/** A handheld scanner "types" a code in well under this per key. */
const WEDGE_KEY_GAP_MS = 60;

function xsrfToken(): string {
    return decodeURIComponent(document.cookie.split('; ').find((row) => row.startsWith('XSRF-TOKEN='))?.split('=')[1] ?? '');
}

/** Short beeps via Web Audio: no sound files to download. */
function feedback(ok: boolean) {
    navigator.vibrate?.(ok ? 80 : [200, 80, 200]);

    try {
        const audio = new AudioContext();
        const tones = ok ? [[880, 0, 0.12]] : [[220, 0, 0.18], [220, 0.25, 0.18]];

        for (const [frequency, start, length] of tones) {
            const oscillator = audio.createOscillator();
            const gain = audio.createGain();
            oscillator.type = ok ? 'sine' : 'square';
            oscillator.frequency.value = frequency;
            gain.gain.value = 0.2;
            oscillator.connect(gain).connect(audio.destination);
            oscillator.start(audio.currentTime + start);
            oscillator.stop(audio.currentTime + start + length);
        }

        setTimeout(() => audio.close(), 800);
    } catch {
        // Audio is a nice-to-have.
    }
}

function CameraScanner({ onCode, paused }: { onCode: (code: string) => void; paused: boolean }) {
    const { t } = useTrans();
    const videoRef = useRef<HTMLVideoElement>(null);
    const pausedRef = useRef(paused);
    const lastRef = useRef<{ code: string; at: number }>({ code: '', at: 0 });
    const [error, setError] = useState<string | null>(null);

    pausedRef.current = paused;

    useEffect(() => {
        if (!window.isSecureContext || !navigator.mediaDevices?.getUserMedia) {
            setError(t('The camera needs a secure (https) connection. Use a handheld scanner or type the code.'));
            return;
        }

        let stop: (() => void) | undefined;
        let cancelled = false;

        (async () => {
            // Loaded on demand so the rest of the site never downloads it.
            const [{ BrowserMultiFormatReader }, { BarcodeFormat, DecodeHintType }] = await Promise.all([import('@zxing/browser'), import('@zxing/library')]);
            const hints = new Map([[DecodeHintType.POSSIBLE_FORMATS, [BarcodeFormat.QR_CODE, BarcodeFormat.CODE_128]]]);
            const reader = new BrowserMultiFormatReader(hints, { delayBetweenScanAttempts: 150 });

            if (cancelled || !videoRef.current) {
                return;
            }

            const controls = await reader.decodeFromConstraints({ video: { facingMode: 'environment' } }, videoRef.current, (result) => {
                if (!result || pausedRef.current) {
                    return;
                }

                const code = result.getText();
                const now = Date.now();

                // The camera sees the same code many times a second.
                if (code === lastRef.current.code && now - lastRef.current.at < 3000) {
                    return;
                }

                lastRef.current = { code, at: now };
                onCode(code);
            });

            stop = () => controls.stop();

            if (cancelled) {
                stop();
            }
        })().catch(() => setError(t('Could not open the camera. Allow camera access, or use a handheld scanner.')));

        return () => {
            cancelled = true;
            stop?.();
        };
    }, [onCode, t]);

    if (error) {
        return <p className="grid aspect-square place-items-center rounded-2xl border border-white/15 p-6 text-center text-sm text-white/70">{error}</p>;
    }

    return (
        <div className="relative aspect-square overflow-hidden rounded-2xl bg-black">
            <video ref={videoRef} className="size-full object-cover" muted playsInline />
            <div className="pointer-events-none absolute inset-[18%] rounded-2xl border-4 border-white/80" aria-hidden />
        </div>
    );
}

function ResultOverlay({ verdict, onClose }: { verdict: Verdict; onClose: () => void }) {
    const { t, locale } = useTrans();
    const ok = verdict.result === 'valid';
    const warn = ok && verdict.wrongGate !== null;

    useEffect(() => {
        const timer = setTimeout(onClose, ok ? 1800 : 3500);

        return () => clearTimeout(timer);
    }, [ok, onClose]);

    const title = {
        valid: t('Valid ticket'),
        already_used: t('Already used'),
        invalid: t('Not a valid ticket'),
        wrong_event: t('Wrong event'),
        void: t('Ticket cancelled'),
        expired: t('Code expired'),
    }[verdict.result];

    const Icon = ok ? (warn ? AlertTriangle : CheckCircle2) : XCircle;

    return (
        <button
            type="button"
            onClick={onClose}
            className={cn('fixed inset-0 z-50 flex flex-col items-center justify-center gap-4 p-8 text-center text-white', ok ? (warn ? 'bg-amber-600' : 'bg-green-600') : 'bg-red-600')}
            role="alert"
            aria-live="assertive"
        >
            <Icon className="size-28" strokeWidth={2.5} aria-hidden />
            <p className="text-4xl font-black tracking-tight uppercase">{title}</p>
            {verdict.checkId && <p className="rounded-full bg-white px-5 py-1.5 text-lg font-black tracking-wide text-green-700 uppercase">{t('Check photo ID')}</p>}
            {verdict.ticket?.n && <p className="text-2xl font-semibold">{verdict.ticket.n}</p>}
            {verdict.result === 'expired' && <p className="max-w-sm text-lg font-semibold">{t('Ask them to open their ticket on their phone and show the live code. Screenshots and printouts do not work for this event.')}</p>}
            {verdict.ticket?.seat && <p className="text-xl">{t('Seat :seat', { seat: verdict.ticket.seat })}</p>}
            {warn && (
                <p className="max-w-sm text-lg font-semibold">
                    {verdict.wrongGate!.length > 0 ? t('This ticket belongs at: :gates', { gates: verdict.wrongGate!.join(', ') }) : t('No gate is set up for this ticket type. Check with your organizer.')}
                </p>
            )}
            {verdict.result === 'already_used' && verdict.ticket?.ci && (
                <p className="text-lg">
                    {t('Entered at :time', { time: `${formatEventDate(verdict.ticket.ci, locale)} ${formatTime(verdict.ticket.ci, locale)}` })}
                    {verdict.ticket.g ? ` · ${verdict.ticket.g}` : ''}
                </p>
            )}
            <p className="mt-6 text-sm opacity-80">{t('Tap to scan the next ticket')}</p>
        </button>
    );
}

function Setup({ organization, onRegistered }: { organization: ScanPageProps['organization']; onRegistered: (token: string) => void }) {
    const { t } = useTrans();
    const [name, setName] = useState('');
    const [error, setError] = useState<string | null>(null);
    const [busy, setBusy] = useState(false);

    const register = async (e: FormEvent) => {
        e.preventDefault();
        setBusy(true);
        setError(null);

        try {
            const response = await fetch(route('scan.devices.store'), {
                method: 'POST',
                headers: { Accept: 'application/json', 'Content-Type': 'application/json', 'X-XSRF-TOKEN': xsrfToken() },
                body: JSON.stringify({ name }),
            });

            if (!response.ok) {
                throw new Error();
            }

            const { token } = await response.json();
            await setSetting('token', token);
            onRegistered(token);
        } catch {
            setError(t('Could not register this device. Check your connection and try again.'));
        } finally {
            setBusy(false);
        }
    };

    return (
        <div className="mx-auto flex min-h-dvh max-w-sm flex-col justify-center gap-6 p-6">
            <div>
                <ScanLine className="size-10 text-primary" aria-hidden />
                <h1 className="mt-4 text-2xl font-bold">{t('Set up this scanner')}</h1>
                <p className="mt-1 text-sm text-white/70">{t('Register this phone once while online. After that it scans tickets even without internet.')}</p>
            </div>

            {organization ? (
                <form onSubmit={register} className="grid gap-4">
                    <Field label={t('Device name')} htmlFor="device-name" hint={t('For example "Main gate phone 1"')}>
                        <Input id="device-name" required maxLength={60} value={name} onChange={(e) => setName(e.target.value)} className="bg-white/5" />
                    </Field>
                    {error && <p className="text-sm text-red-400">{error}</p>}
                    <Button type="submit" size="lg" disabled={busy}>
                        {t('Register for :organization', { organization: organization.name })}
                    </Button>
                </form>
            ) : (
                <a href={route('scan.setup')} className="inline-flex h-11 items-center justify-center rounded-lg bg-primary px-6 font-semibold text-primary-foreground">
                    {t('Sign in with your team account')}
                </a>
            )}
        </div>
    );
}

function ChooseEvent({ token, onChosen, onRevoked }: { token: string; onChosen: (event: EventChoice, gate: Gate | null) => void; onRevoked: () => void }) {
    const { t, locale } = useTrans();
    const [events, setEvents] = useState<EventChoice[] | null>(null);
    const [eventUlid, setEventUlid] = useState('');
    const [gateId, setGateId] = useState('');
    const [error, setError] = useState<string | null>(null);

    useEffect(() => {
        listEvents(token)
            .then(({ events: list }) => {
                setEvents(list);
                setEventUlid(list[0]?.ulid ?? '');
            })
            .catch((exception) => (exception instanceof RevokedError ? onRevoked() : setError(t('You need internet to choose an event.'))));
    }, [token, onRevoked, t]);

    const chosen = events?.find((event) => event.ulid === eventUlid);

    return (
        <div className="mx-auto flex min-h-dvh max-w-sm flex-col justify-center gap-6 p-6">
            <h1 className="text-2xl font-bold">{t('Which event?')}</h1>
            {error && <p className="text-sm text-red-400">{error}</p>}
            {events === null && !error && <p className="animate-pulse text-white/70">{t('Loading events…')}</p>}
            {events?.length === 0 && <p className="text-white/70">{t('No events to scan in the next 60 days.')}</p>}
            {chosen && (
                <form
                    className="grid gap-4"
                    onSubmit={(e) => {
                        e.preventDefault();
                        const gate = chosen.gates.find((candidate) => String(candidate.id) === gateId);
                        onChosen(chosen, gate ? { ...gate, ticket_type_ids: null } : null);
                    }}
                >
                    <Field label={t('Event')} htmlFor="event">
                        <NativeSelect id="event" value={eventUlid} onChange={(e) => (setEventUlid(e.target.value), setGateId(''))} className="bg-white/5">
                            {events!.map((event) => (
                                <option key={event.ulid} value={event.ulid}>
                                    {event.title} · {formatEventDate(event.starts_at, locale)}
                                </option>
                            ))}
                        </NativeSelect>
                    </Field>
                    {chosen.gates.length > 0 && (
                        <Field label={t('Gate')} htmlFor="gate">
                            <NativeSelect id="gate" value={gateId} onChange={(e) => setGateId(e.target.value)} className="bg-white/5">
                                <option value="">{t('Any gate')}</option>
                                {chosen.gates.map((gate) => (
                                    <option key={gate.id} value={gate.id}>
                                        {gate.name}
                                    </option>
                                ))}
                            </NativeSelect>
                        </Field>
                    )}
                    <Button type="submit" size="lg">
                        {t('Download tickets and start')}
                    </Button>
                </form>
            )}
        </div>
    );
}

export default function ScanPage({ organization }: ScanPageProps) {
    const { t, locale } = useTrans();
    const [ready, setReady] = useState(false);
    const [token, setToken] = useState<string | null>(null);
    const [event, setEvent] = useState<ScannerEvent | null>(null);
    const [gate, setGate] = useState<Gate | null>(null);
    const [online, setOnline] = useState(typeof navigator === 'undefined' ? true : navigator.onLine);
    const [verdict, setVerdict] = useState<Verdict | null>(null);
    const [recent, setRecent] = useState<Verdict[]>([]);
    const [stats, setStats] = useState({ total: 0, inside: 0, pending: 0 });
    const [lastSyncAt, setLastSyncAt] = useState<string | null>(null);
    const [syncing, setSyncing] = useState(false);
    const [notice, setNotice] = useState<string | null>(null);
    const [cameraOn, setCameraOn] = useState(true);
    const [manual, setManual] = useState('');
    const verdictRef = useRef<Verdict | null>(null);
    verdictRef.current = verdict;

    const refreshStats = useCallback(async () => {
        const [tickets, queue] = await Promise.all([allTickets(), queuedScans()]);
        setStats({ total: tickets.filter((ticket) => ticket.st === 'valid' || ticket.st === 'used').length, inside: tickets.filter((ticket) => ticket.st === 'used').length, pending: queue.length });
    }, []);

    const forget = useCallback(async () => {
        await clearTickets();
        await Promise.all(['token', 'event', 'gate', 'lastSyncAt'].map(deleteSetting));
        setToken(null);
        setEvent(null);
        setGate(null);
    }, []);

    const onRevoked = useCallback(() => {
        setNotice(t('This scanner was revoked by the organizer. Register it again to keep scanning.'));
        void forget();
    }, [forget, t]);

    const runSync = useCallback(
        async (full = false) => {
            if (!token || !event || !navigator.onLine) {
                return;
            }

            setSyncing(true);

            try {
                const outcome = await sync(token, event.ulid, full);
                setEvent(outcome.event);
                setGate((current) => (current ? (outcome.event.gates.find((candidate) => candidate.id === current.id) ?? current) : null));
                setLastSyncAt(new Date().toISOString());

                if (outcome.conflicts > 0) {
                    setNotice(t(':count tickets were also scanned at another gate. The earlier scan counts.', { count: outcome.conflicts }));
                }
            } catch (exception) {
                if (exception instanceof RevokedError) {
                    onRevoked();
                }
            } finally {
                setSyncing(false);
                await refreshStats();
            }
        },
        [token, event, onRevoked, refreshStats, t],
    );

    // Restore the device's setup from IndexedDB.
    useEffect(() => {
        (async () => {
            setToken((await getSetting<string>('token')) ?? null);
            setEvent((await getSetting<ScannerEvent>('event')) ?? null);
            setGate((await getSetting<Gate>('gate')) ?? null);
            setLastSyncAt((await getSetting<string>('lastSyncAt')) ?? null);
            await refreshStats();
            setReady(true);
        })();
    }, [refreshStats]);

    useEffect(() => {
        const update = () => setOnline(navigator.onLine);
        window.addEventListener('online', update);
        window.addEventListener('offline', update);

        return () => {
            window.removeEventListener('online', update);
            window.removeEventListener('offline', update);
        };
    }, []);

    useEffect(() => {
        if (!event) {
            return;
        }

        void runSync();
        const timer = setInterval(() => void runSync(), SYNC_INTERVAL_MS);

        return () => clearInterval(timer);
        // eslint-disable-next-line react-hooks/exhaustive-deps
    }, [event?.ulid, token, online]);

    const handleCode = useCallback(
        async (code: string) => {
            if (!event || verdictRef.current || code.trim() === '') {
                return;
            }

            const result = await scan(code, event, gate, navigator.onLine);
            feedback(result.result === 'valid');
            setVerdict(result);
            setRecent((list) => [result, ...list].slice(0, 6));
            await refreshStats();
        },
        [event, gate, refreshStats],
    );

    // Keyboard-wedge handhelds type the code fast and press Enter.
    useEffect(() => {
        let buffer = '';
        let last = 0;

        const onKey = (e: KeyboardEvent) => {
            if ((e.target as HTMLElement)?.tagName === 'INPUT' || (e.target as HTMLElement)?.tagName === 'SELECT') {
                return;
            }

            const now = Date.now();

            if (now - last > WEDGE_KEY_GAP_MS * 4) {
                buffer = '';
            }

            last = now;

            if (e.key === 'Enter') {
                if (buffer.length >= 12) {
                    void handleCode(buffer);
                }

                buffer = '';
            } else if (e.key.length === 1) {
                buffer += e.key;
            }
        };

        window.addEventListener('keydown', onKey);

        return () => window.removeEventListener('keydown', onKey);
    }, [handleCode]);

    const chooseEvent = async (choice: EventChoice, chosenGate: Gate | null) => {
        if (!token) {
            return;
        }

        setSyncing(true);

        try {
            if (event?.ulid !== choice.ulid) {
                await clearTickets();
            }

            const outcome = await sync(token, choice.ulid, true);
            const fullGate = chosenGate ? (outcome.event.gates.find((candidate) => candidate.id === chosenGate.id) ?? null) : null;
            await setSetting('gate', fullGate);
            setGate(fullGate);
            setEvent(outcome.event);
            setLastSyncAt(new Date().toISOString());
            await refreshStats();
        } catch (exception) {
            exception instanceof RevokedError ? onRevoked() : setNotice(t('Downloading tickets failed. Check your connection and try again.'));
        } finally {
            setSyncing(false);
        }
    };

    const changeEvent = async () => {
        await runSync();

        if ((await queuedScans()).length > 0) {
            setNotice(t('Some scans have not synced yet. Connect to the internet before changing event.'));
            return;
        }

        await deleteSetting('event');
        setEvent(null);
    };

    return (
        <main className="dark min-h-dvh bg-zinc-950 text-white">
            <Head title={t('Scanner')}>
                <link rel="manifest" href="/scan.webmanifest" />
                <meta name="theme-color" content="#09090b" />
            </Head>

            {notice && (
                <button type="button" onClick={() => setNotice(null)} className="fixed inset-x-0 top-0 z-40 bg-amber-500 px-4 py-3 text-left text-sm font-medium text-black">
                    {notice}
                </button>
            )}

            {!ready ? null : !token ? (
                <Setup organization={organization} onRegistered={setToken} />
            ) : !event ? (
                syncing ? (
                    <p className="grid min-h-dvh animate-pulse place-items-center text-white/70">{t('Downloading tickets…')}</p>
                ) : (
                    <ChooseEvent token={token} onChosen={chooseEvent} onRevoked={onRevoked} />
                )
            ) : (
                <div className="mx-auto flex min-h-dvh max-w-md flex-col gap-4 p-4">
                    <header className="flex items-start justify-between gap-3">
                        <div className="min-w-0">
                            <h1 className="truncate font-bold">{event.title}</h1>
                            <p className="text-sm text-white/60">
                                {gate?.name ?? t('Any gate')} · {formatTime(event.starts_at, locale)}
                            </p>
                        </div>
                        <span className={cn('inline-flex shrink-0 items-center gap-1.5 rounded-full px-2.5 py-1 text-xs font-semibold', online ? 'bg-green-500/15 text-green-400' : 'bg-amber-500/15 text-amber-400')}>
                            {online ? <Wifi className="size-3.5" aria-hidden /> : <WifiOff className="size-3.5" aria-hidden />}
                            {online ? t('Online') : t('Offline')}
                        </span>
                    </header>

                    <dl className="grid grid-cols-3 gap-2 text-center">
                        <div className="rounded-xl bg-white/5 p-3">
                            <dt className="text-xs text-white/60">{t('Checked in')}</dt>
                            <dd className="text-2xl font-bold tabular-nums">{stats.inside}</dd>
                        </div>
                        <div className="rounded-xl bg-white/5 p-3">
                            <dt className="text-xs text-white/60">{t('Tickets')}</dt>
                            <dd className="text-2xl font-bold tabular-nums">{stats.total}</dd>
                        </div>
                        <div className="rounded-xl bg-white/5 p-3">
                            <dt className="text-xs text-white/60">{t('To sync')}</dt>
                            <dd className={cn('text-2xl font-bold tabular-nums', stats.pending > 0 && 'text-amber-400')}>{stats.pending}</dd>
                        </div>
                    </dl>

                    {cameraOn ? <CameraScanner onCode={handleCode} paused={verdict !== null} /> : (
                        <p className="grid aspect-[2/1] place-items-center rounded-2xl border border-dashed border-white/20 p-6 text-center text-sm text-white/70">
                            <span>
                                <Keyboard className="mx-auto mb-2 size-8" aria-hidden />
                                {t('Camera off. Scan with a handheld scanner or type the code below.')}
                            </span>
                        </p>
                    )}

                    <form
                        className="flex gap-2"
                        onSubmit={(e) => {
                            e.preventDefault();
                            void handleCode(manual);
                            setManual('');
                        }}
                    >
                        <Input
                            aria-label={t('Ticket code')}
                            placeholder={t('Type the 12-digit code')}
                            inputMode="numeric"
                            value={manual}
                            onChange={(e) => setManual(e.target.value)}
                            className="h-12 bg-white/5 text-lg tracking-widest"
                        />
                        <Button type="submit" size="lg" className="h-12">
                            {t('Check')}
                        </Button>
                    </form>

                    {recent.length > 0 && (
                        <ul className="divide-y divide-white/10 rounded-xl bg-white/5 text-sm">
                            {recent.map((item) => (
                                <li key={item.scannedAt + item.code} className="flex items-center gap-3 px-3 py-2">
                                    {item.result === 'valid' ? <CheckCircle2 className="size-4 shrink-0 text-green-400" aria-hidden /> : <XCircle className="size-4 shrink-0 text-red-400" aria-hidden />}
                                    <span className="min-w-0 flex-1 truncate">{item.ticket?.n ?? item.code}</span>
                                    <span className="text-white/50 tabular-nums">{formatTime(item.scannedAt, locale)}</span>
                                </li>
                            ))}
                        </ul>
                    )}

                    <footer className="mt-auto grid grid-cols-3 gap-2 pt-2 text-xs">
                        <Button variant="ghost" className="h-auto flex-col gap-1 py-2 text-white/80" onClick={() => setCameraOn((on) => !on)}>
                            {cameraOn ? <CameraOff /> : <Camera />} {cameraOn ? t('Camera off') : t('Camera on')}
                        </Button>
                        <Button variant="ghost" className="h-auto flex-col gap-1 py-2 text-white/80" onClick={() => void runSync()} disabled={syncing || !online}>
                            <RefreshCw className={cn(syncing && 'animate-spin')} /> {lastSyncAt ? t('Synced :time', { time: formatTime(lastSyncAt, locale) }) : t('Sync now')}
                        </Button>
                        <Button variant="ghost" className="h-auto flex-col gap-1 py-2 text-white/80" onClick={() => void changeEvent()}>
                            <LogOut /> {t('Change event')}
                        </Button>
                    </footer>
                </div>
            )}

            {verdict && <ResultOverlay verdict={verdict} onClose={() => setVerdict(null)} />}
        </main>
    );
}
