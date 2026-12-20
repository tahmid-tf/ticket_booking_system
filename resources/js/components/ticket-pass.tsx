import JsBarcode from 'jsbarcode';
import { QRCodeSVG } from 'qrcode.react';
import { Maximize2 } from 'lucide-react';
import { useEffect, useRef, useState } from 'react';
import { Dialog, DialogContent } from '@/components/ui/overlay';
import { Badge } from '@/components/ui/primitives';
import { useTrans } from '@/hooks/use-trans';
import { formatDateRange } from '@/lib/dates';
import { currentStep, ROTATING_STEP_SECONDS, rotatingPayload } from '@/lib/rotating-code';

/** A ticket as the server sends it (TicketPassResource). */
export interface TicketPassData {
    ulid: string;
    /** Readable ticket number, e.g. DN-01. */
    number: string;
    code: string | null;
    short_code: string | null;
    status: 'valid' | 'used' | 'void' | 'transferred';
    event_cancelled: boolean;
    event_slug: string;
    event_title: string;
    starts_at: string;
    ends_at: string | null;
    is_past: boolean;
    venue: string | null;
    ticket_type: string;
    holder: string | null;
    seat: string | null;
    /** Null while entry gates are switched off. */
    gates: string[] | null;
    order_reference: string;
    checked_in_at: string | null;
    rotation_key: string | null;
    requires_id_check: boolean;
    can_transfer: boolean;
    transfer_blocked: string | null;
    links: { view: string; pdf: string; apple: string | null; google: string | null };
}

/**
 * Draw the ticket's numeric code as a Code 128 barcode for handheld scanners. Redraw it
 * when the buyer switches tickets.
 */
export function Barcode({ value, className }: { value: string; className?: string }) {
    const ref = useRef<SVGSVGElement>(null);

    useEffect(() => {
        if (ref.current) {
            JsBarcode(ref.current, value, { format: 'CODE128', displayValue: true, height: 56, margin: 0, fontSize: 14, background: 'transparent' });
        }
    }, [value]);

    return <svg ref={ref} className={className} role="img" aria-label={`Barcode ${value}`} />;
}

/**
 * A QR code that changes every 30 seconds, drawn on the phone from the
 * ticket's own key so it keeps working offline. The ticking clock and
 * countdown show gate staff it is live, not a screenshot.
 */
function LiveQrCode({ ulid, rotationKey, size = 208 }: { ulid: string; rotationKey: string; size?: number }) {
    const { t } = useTrans();
    const [now, setNow] = useState(() => Date.now());
    const [code, setCode] = useState<string | null>(null);
    const step = currentStep(now);

    useEffect(() => {
        const id = window.setInterval(() => setNow(Date.now()), 1000);

        return () => window.clearInterval(id);
    }, []);

    useEffect(() => {
        let cancelled = false;
        rotatingPayload(ulid, rotationKey, step).then((payload) => !cancelled && setCode(payload));

        return () => {
            cancelled = true;
        };
    }, [ulid, rotationKey, step]);

    const secondsLeft = ROTATING_STEP_SECONDS - (Math.floor(now / 1000) % ROTATING_STEP_SECONDS);

    return (
        <div className="flex flex-col items-center gap-3">
            {code ? (
                <QRCodeSVG value={code} size={size} level="Q" marginSize={0} title={t('Live ticket QR code')} className="h-auto max-w-full" />
            ) : (
                <div className="animate-pulse rounded-lg bg-zinc-200" style={{ width: size, height: size, maxWidth: '100%' }} />
            )}
            <div className="h-1.5 overflow-hidden rounded-full bg-zinc-200" style={{ width: size, maxWidth: '100%' }} aria-hidden>
                <div className="h-full bg-zinc-900 transition-[width] duration-1000 ease-linear" style={{ width: `${(secondsLeft / ROTATING_STEP_SECONDS) * 100}%` }} />
            </div>
            <p className="flex items-center gap-2 text-xs font-medium">
                <span className="size-2 animate-pulse rounded-full bg-emerald-500" aria-hidden />
                {t('Live code')} · <time className="tabular-nums">{new Date(now).toLocaleTimeString('en-GB')}</time>
            </p>
        </div>
    );
}

/**
 * The ticket's codes drawn on white, at any size. Shared by the pass and the enlarged view.
 */
function TicketCodes({ ticket, size }: { ticket: TicketPassData; size: number }) {
    const { t } = useTrans();

    return ticket.rotation_key !== null ? (
        <LiveQrCode ulid={ticket.ulid} rotationKey={ticket.rotation_key} size={size} />
    ) : (
        <>
            <QRCodeSVG value={ticket.code!} size={size} level="Q" marginSize={0} title={t('Ticket QR code')} className="h-auto max-w-full" />
            <Barcode value={ticket.short_code!} className="h-20 w-full max-w-72" />
        </>
    );
}

/**
 * Full-screen QR on white so a gate scanner reads it at a glance.
 */
function EnlargedCode({ ticket, open, onOpenChange }: { ticket: TicketPassData; open: boolean; onOpenChange: (open: boolean) => void }) {
    const { t } = useTrans();

    return (
        <Dialog open={open} onOpenChange={onOpenChange}>
            <DialogContent
                title={ticket.event_title}
                description={[ticket.number, ticket.ticket_type, ticket.holder].filter(Boolean).join(' · ')}
                className="max-h-[100dvh] w-[min(100vw,30rem)] border-0 bg-white text-black sm:rounded-3xl [&>div:first-child>p]:text-zinc-600 [&>button]:text-zinc-600 [&>button:hover]:bg-zinc-100"
            >
                <div className="flex flex-col items-center gap-4 py-2">
                    <TicketCodes ticket={ticket} size={320} />
                    {ticket.seat && <p className="text-lg font-semibold">{t('Seat :seat', { seat: ticket.seat })}</p>}
                    <p className="text-center text-sm text-zinc-600">{t('Turn your screen brightness up and hold the phone steady in front of the scanner.')}</p>
                </div>
            </DialogContent>
        </Dialog>
    );
}

/**
 * Mobile ticket with both a QR code and a Code128 barcode, so phone cameras
 * and cheap laser handhelds can both scan it. Codes stay dark-on-white in
 * dark mode for scanner contrast.
 */
export function TicketPass({ ticket }: { ticket: TicketPassData }) {
    const { t, locale } = useTrans();
    const isRotating = ticket.rotation_key !== null;
    const isLive = isRotating || (ticket.code !== null && ticket.short_code !== null);
    const [enlarged, setEnlarged] = useState(false);
    const statusBadge =
        ticket.event_cancelled ? (
            <Badge className="bg-white/95 text-destructive">{t('Event cancelled')}</Badge>
        ) : ticket.status === 'used' ? (
            <Badge className="bg-white/95 text-emerald-700">{t('Checked in')}</Badge>
        ) : ticket.status === 'valid' ? (
            <Badge className="bg-white/20 text-white">{ticket.is_past ? t('Not used') : t('Ready to scan')}</Badge>
        ) : (
            <Badge className="bg-white/95 text-destructive">{t('Not valid')}</Badge>
        );

    return (
        <article className="mx-auto w-full max-w-sm overflow-hidden rounded-3xl border bg-card shadow-sm">
            <div className="bg-primary px-6 py-5 text-primary-foreground">
                <div className="flex items-start justify-between gap-3">
                    <p className="text-xs font-semibold tracking-wider uppercase opacity-80">{ticket.ticket_type}</p>
                    {statusBadge}
                </div>
                <h3 className="mt-1 text-lg leading-snug font-bold">{ticket.event_title}</h3>
                <p className="mt-1 text-sm opacity-90">{formatDateRange(ticket.starts_at, ticket.ends_at, locale)}</p>
            </div>

            <dl className="grid grid-cols-2 gap-x-4 gap-y-3 px-6 py-5 text-sm">
                <div className="col-span-2">
                    <dt className="text-muted-foreground">{t('Venue')}</dt>
                    <dd className="font-medium">{ticket.venue ?? t('Online event')}</dd>
                </div>
                <div>
                    <dt className="text-muted-foreground">{t('Ticket number')}</dt>
                    <dd className="font-mono font-semibold">{ticket.number}</dd>
                </div>
                <div>
                    <dt className="text-muted-foreground">{t('Name')}</dt>
                    <dd className="font-medium">{ticket.holder ?? '—'}</dd>
                </div>
                {(ticket.seat || ticket.gates) && (
                    <div>
                        <dt className="text-muted-foreground">{ticket.seat ? t('Seat') : t('Gate')}</dt>
                        <dd className="font-medium">{ticket.seat ?? (ticket.gates?.join(', ') || t('Any'))}</dd>
                    </div>
                )}
            </dl>

            <div className="relative border-t border-dashed px-6 py-6">
                <span className="absolute -top-3 -left-3 size-6 rounded-full border bg-background" aria-hidden />
                <span className="absolute -top-3 -right-3 size-6 rounded-full border bg-background" aria-hidden />
                {isLive ? (
                    <>
                        <button
                            type="button"
                            onClick={() => setEnlarged(true)}
                            className="group relative flex w-full flex-col items-center gap-4 rounded-2xl bg-white p-5 text-black outline-none focus-visible:ring-2 focus-visible:ring-ring"
                            aria-label={t('Show the code bigger')}
                        >
                            <TicketCodes ticket={ticket} size={isRotating ? 208 : 184} />
                            <span className="absolute top-3 right-3 grid size-8 place-items-center rounded-full bg-zinc-100 text-zinc-600 transition-colors group-hover:bg-zinc-200" aria-hidden>
                                <Maximize2 className="size-4" />
                            </span>
                        </button>
                        <p className="mt-2 text-center text-xs font-medium text-primary">{t('Tap the code to make it bigger')}</p>
                        <EnlargedCode ticket={ticket} open={enlarged} onOpenChange={setEnlarged} />
                        <p className="mt-3 text-center text-xs text-muted-foreground">
                            {ticket.status === 'used'
                                ? t('Checked in. Enjoy the event!')
                                : isRotating
                                  ? t('This code changes every 30 seconds. Screenshots will not work, so open this page at the gate.')
                                  : t('Show this at the gate. Works offline.')}
                        </p>
                        {ticket.requires_id_check && ticket.status === 'valid' && <p className="mt-2 text-center text-xs font-semibold">{t('Bring a photo ID that matches the name on this ticket.')}</p>}
                    </>
                ) : (
                    <p className="rounded-2xl bg-muted p-6 text-center text-sm font-medium text-muted-foreground">
                        {ticket.event_cancelled ? t('This event has been cancelled, so this ticket no longer works.') : ticket.status === 'transferred' ? t('This ticket was transferred and no longer works.') : t('This ticket is no longer valid.')}
                    </p>
                )}
            </div>
        </article>
    );
}
