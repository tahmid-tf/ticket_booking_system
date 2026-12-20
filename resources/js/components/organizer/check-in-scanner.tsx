import { router } from '@inertiajs/react';
import { Camera, CameraOff, CheckCircle2, IdCard, XCircle } from 'lucide-react';
import { useEffect, useRef, useState, type FormEvent } from 'react';
import { CameraScanner, scanFeedback } from '@/components/camera-scanner';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { Badge, Card } from '@/components/ui/primitives';
import { useTrans } from '@/hooks/use-trans';
import { formatEventDate, formatTime } from '@/lib/dates';
import { cn } from '@/lib/utils';

export type ScanResult = 'valid' | 'already_used' | 'invalid' | 'wrong_event' | 'void' | 'expired' | 'event_ended';

interface ScannedTicket {
    number: string | null;
    holder: string | null;
    type: string | null;
    seat: string | null;
    checked_in_at: string | null;
    /** Only sent with "confirm" and "already_used". */
    phone: string | null;
    email: string | null;
}

interface Answer {
    /** "confirm" asks staff to check the person behind a typed ticket number. */
    result: ScanResult | 'confirm';
    ticket: ScannedTicket | null;
    check_id: boolean;
}

/** How long a result covers the camera before the next ticket can be read. */
const RESULT_MS = { ok: 1500, refused: 3000 };

const SCAN_TIMEOUT_MS = 10_000;

function xsrfToken(): string {
    return decodeURIComponent(document.cookie.split('; ').find((row) => row.startsWith('XSRF-TOKEN='))?.split('=')[1] ?? '');
}

function useResultText() {
    const { t } = useTrans();

    return (answer: Answer): string =>
        ({
            valid: t('Checked in'),
            already_used: t('Already checked in'),
            invalid: t('Not a valid ticket'),
            wrong_event: t('Wrong event'),
            void: t('Ticket cancelled'),
            expired: t('Code expired'),
            event_ended: t('Event has ended'),
            confirm: t('Is this the right person?'),
        })[answer.result];
}

/**
 * Show the ticket details supplied by the server and explain what gate staff should do when
 * a live code has expired.
 */
function TicketLines({ answer }: { answer: Answer }) {
    const { t, locale } = useTrans();
    const { ticket, result } = answer;
    const when = (date: string) => `${formatEventDate(date, locale)} ${formatTime(date, locale)}`;

    return (
        <>
            {ticket && (
                <>
                    <p className="text-lg font-semibold">{ticket.holder ?? '—'}</p>
                    <p className="text-sm">{[ticket.number, ticket.type, ticket.seat && t('Seat :seat', { seat: ticket.seat })].filter(Boolean).join(' · ')}</p>
                    {ticket.phone && <p className="mt-1 text-sm">{ticket.phone}</p>}
                    {ticket.email && <p className="text-sm break-all">{ticket.email}</p>}
                </>
            )}
            {(result === 'already_used' || result === 'confirm') && ticket?.checked_in_at && <p className="text-sm">{t('Entered at :time', { time: when(ticket.checked_in_at) })}</p>}
            {result === 'event_ended' && <p className="text-sm">{t('This event is over, so nobody can be checked in any more.')}</p>}
            {result === 'expired' && <p className="text-sm">{t('Ask them to open their ticket on their phone and show the live code. Screenshots and printouts do not work for this event.')}</p>}
        </>
    );
}

/**
 * Checks people in with this device's camera, a plugged-in barcode
 * scanner, or a typed ticket number. The server decides every scan.
 */
export function CheckInScanner({ eventUlid }: { eventUlid: string }) {
    const { t } = useTrans();
    const resultText = useResultText();
    const [cameraOn, setCameraOn] = useState(false);
    const [typed, setTyped] = useState('');
    const [answer, setAnswer] = useState<Answer | null>(null);
    const [covering, setCovering] = useState(false);
    const [error, setError] = useState<string | null>(null);
    const [busy, setBusy] = useState(false);
    const busyRef = useRef(false);

    /**
     * Allow only one scan request at a time. A confirmation prompt leaves the typed code in
     * place until staff confirm the holder and receive a final result.
     */
    const send = async (code: string, confirmed = false) => {
        if (busyRef.current || code.trim() === '') {
            return;
        }

        busyRef.current = true;
        setBusy(true);
        setError(null);

        try {
            const response = await fetch(route('organizer.check-in.scan', eventUlid), {
                method: 'POST',
                headers: { Accept: 'application/json', 'Content-Type': 'application/json', 'X-XSRF-TOKEN': xsrfToken() },
                body: JSON.stringify({ code: code.trim(), confirmed }),
                // A dead connection must not leave the scanner waiting.
                signal: AbortSignal.timeout(SCAN_TIMEOUT_MS),
            });

            if (!response.ok) {
                throw new Error();
            }

            const next: Answer = await response.json();
            setAnswer(next);

            if (next.result !== 'confirm') {
                scanFeedback(next.result === 'valid');
                setCovering(true);
                setTyped('');
                router.reload({ only: ['stats'] });
            }
        } catch {
            setAnswer(null);
            scanFeedback(false);
            setError(t('No answer from the server. Check your internet connection and scan again. If this keeps happening, refresh the page.'));
        } finally {
            busyRef.current = false;
            setBusy(false);
        }
    };

    useEffect(() => {
        if (!covering || !answer) {
            return;
        }

        const timer = window.setTimeout(() => setCovering(false), answer.result === 'valid' ? RESULT_MS.ok : RESULT_MS.refused);

        return () => window.clearTimeout(timer);
    }, [covering, answer]);

    const submit = (e: FormEvent) => {
        e.preventDefault();
        void send(typed);
    };

    const ok = answer?.result === 'valid';
    const tone = ok ? 'bg-green-600 text-white' : 'bg-red-600 text-white';
    const Icon = ok ? CheckCircle2 : XCircle;

    return (
        <Card className="grid grid-cols-1 gap-6 p-4 sm:p-6 lg:grid-cols-[minmax(0,22rem)_minmax(0,1fr)]">
            <div className="relative">
                {cameraOn ? (
                    <CameraScanner onCode={(code) => void send(code)} paused={covering || busy || answer?.result === 'confirm'} />
                ) : (
                    <button
                        type="button"
                        onClick={() => setCameraOn(true)}
                        className="grid aspect-square w-full place-content-center justify-items-center gap-3 rounded-2xl border border-dashed bg-muted/40 p-6 text-center hover:bg-muted"
                    >
                        <Camera className="size-10 text-primary" aria-hidden />
                        <span className="font-semibold">{t('Start camera')}</span>
                        <span className="text-sm text-muted-foreground">{t('Uses the camera of this phone or computer.')}</span>
                    </button>
                )}
                {cameraOn && covering && answer && (
                    <button type="button" onClick={() => setCovering(false)} className={cn('absolute inset-0 grid place-content-center justify-items-center gap-2 rounded-2xl p-6 text-center', tone)}>
                        <Icon className="size-20" strokeWidth={2.5} aria-hidden />
                        <span className="text-2xl font-black uppercase">{resultText(answer)}</span>
                        {answer.ticket && (
                            <span className="text-lg font-semibold">
                                {answer.ticket.number} · {answer.ticket.holder}
                            </span>
                        )}
                    </button>
                )}
            </div>

            <div className="grid grid-cols-1 content-start gap-4">
                <div className="flex flex-wrap items-center justify-between gap-3">
                    <h2 className="text-lg font-semibold">{t('Scan tickets')}</h2>
                    {cameraOn && (
                        <Button variant="outline" size="sm" onClick={() => (setCameraOn(false), setCovering(false))}>
                            <CameraOff /> {t('Stop camera')}
                        </Button>
                    )}
                </div>

                <p className="text-sm text-muted-foreground">{t('Scan the QR code on their ticket. Each ticket lets one person in, once.')}</p>

                <form onSubmit={submit} className="flex gap-2">
                    <Input aria-label={t('Ticket number')} placeholder={t('Or type the ticket number')} value={typed} onChange={(e) => setTyped(e.target.value)} maxLength={255} autoComplete="off" />
                    <Button type="submit" variant="outline" disabled={busy || typed.trim() === ''}>
                        {t('Find')}
                    </Button>
                </form>

                <div aria-live="assertive">
                    {error && (
                        <p className="rounded-xl border border-destructive/40 bg-destructive/10 p-4 text-sm font-medium" role="alert">
                            {error}
                        </p>
                    )}

                    {answer?.result === 'confirm' && (
                        <div className="grid gap-3 rounded-xl border p-4">
                            {answer.ticket?.checked_in_at ? (
                                <Badge variant="destructive" className="justify-self-start">
                                    <XCircle aria-hidden /> {t('Already checked in')}
                                </Badge>
                            ) : (
                                <p className="font-semibold">{resultText(answer)}</p>
                            )}
                            <div>
                                <TicketLines answer={answer} />
                            </div>
                            <div className="flex flex-wrap gap-2">
                                {!answer.ticket?.checked_in_at && (
                                    <Button onClick={() => void send(answer.ticket?.number ?? '', true)} disabled={busy}>
                                        {t('Check in')}
                                    </Button>
                                )}
                                <Button variant={answer.ticket?.checked_in_at ? 'outline' : 'ghost'} onClick={() => setAnswer(null)}>
                                    {answer.ticket?.checked_in_at ? t('Close') : t('Cancel')}
                                </Button>
                            </div>
                        </div>
                    )}

                    {answer && answer.result !== 'confirm' && (
                        <div className={cn('flex items-start gap-3 rounded-xl p-4', tone)}>
                            <Icon className="size-8 shrink-0" aria-hidden />
                            <div className="min-w-0">
                                <p className="text-xl font-bold">{resultText(answer)}</p>
                                <TicketLines answer={answer} />
                                {ok && answer.check_id && (
                                    <p className="mt-2 inline-flex items-center gap-1.5 rounded-full bg-white px-3 py-1 text-sm font-bold text-green-700">
                                        <IdCard className="size-4" aria-hidden /> {t('Check photo ID')}
                                    </p>
                                )}
                            </div>
                        </div>
                    )}
                </div>
            </div>
        </Card>
    );
}
