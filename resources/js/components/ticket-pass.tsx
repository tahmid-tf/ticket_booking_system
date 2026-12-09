import JsBarcode from 'jsbarcode';
import { QRCodeSVG } from 'qrcode.react';
import { useEffect, useRef } from 'react';
import { useTrans } from '@/hooks/use-trans';
import { formatEventDate, formatTime } from '@/lib/dates';

export interface TicketPassData {
    code: string;
    shortCode: string;
    eventTitle: string;
    startsAt: string;
    venue: string;
    ticketType: string;
    holder: string;
    seat?: string;
    gate?: string;
}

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
 * Mobile ticket with both a QR code and a Code128 barcode, so phone cameras
 * and cheap laser handhelds can both scan it. Codes stay dark-on-white in
 * dark mode for scanner contrast.
 */
export function TicketPass({ ticket }: { ticket: TicketPassData }) {
    const { t, locale } = useTrans();

    return (
        <article className="mx-auto w-full max-w-sm overflow-hidden rounded-3xl border bg-card shadow-sm">
            <div className="bg-primary px-6 py-5 text-primary-foreground">
                <p className="text-xs font-semibold tracking-wider uppercase opacity-80">{ticket.ticketType}</p>
                <h3 className="mt-1 text-lg font-bold leading-snug">{ticket.eventTitle}</h3>
                <p className="mt-1 text-sm opacity-90">
                    {formatEventDate(ticket.startsAt, locale)} · {formatTime(ticket.startsAt, locale)}
                </p>
            </div>

            <dl className="grid grid-cols-2 gap-x-4 gap-y-3 px-6 py-5 text-sm">
                <div className="col-span-2">
                    <dt className="text-muted-foreground">{t('Venue')}</dt>
                    <dd className="font-medium">{ticket.venue}</dd>
                </div>
                <div>
                    <dt className="text-muted-foreground">{t('Name')}</dt>
                    <dd className="font-medium">{ticket.holder}</dd>
                </div>
                <div>
                    <dt className="text-muted-foreground">{ticket.seat ? t('Seat') : t('Gate')}</dt>
                    <dd className="font-medium">{ticket.seat ?? ticket.gate ?? t('Any')}</dd>
                </div>
            </dl>

            <div className="relative border-t border-dashed px-6 py-6">
                <span className="absolute -top-3 -left-3 size-6 rounded-full border bg-background" aria-hidden />
                <span className="absolute -top-3 -right-3 size-6 rounded-full border bg-background" aria-hidden />
                <div className="flex flex-col items-center gap-4 rounded-2xl bg-white p-5 text-black">
                    <QRCodeSVG value={ticket.code} size={184} level="Q" marginSize={0} title={t('Ticket QR code')} />
                    <Barcode value={ticket.shortCode} className="h-20 w-full max-w-64" />
                </div>
                <p className="mt-3 text-center text-xs text-muted-foreground">{t('Show this at the gate. Works offline.')}</p>
            </div>
        </article>
    );
}
