import { Head, Link, router, usePoll } from '@inertiajs/react';
import { Armchair, CalendarPlus, Download, CheckCircle2, Clock, Loader2, RotateCcw, Ticket, XCircle } from 'lucide-react';
import { motion } from 'motion/react';
import { useEffect, useState, type ReactNode } from 'react';
import { buttonVariants } from '@/components/ui/button';
import { Badge, Card } from '@/components/ui/primitives';
import { useTrans } from '@/hooks/use-trans';
import PublicLayout from '@/layouts/public-layout';
import { formatDateRange } from '@/lib/dates';
import { formatMoney } from '@/lib/money';
import { cn } from '@/lib/utils';

type OrderStatus = 'pending' | 'paid' | 'failed' | 'cancelled' | 'refunded' | 'partially_refunded';

type OrderTicket = { ulid: string; type: string; seat: string | null; holder: string | null; number: string; status: string };

type OrderPageProps = {
    order: {
        ulid: string;
        reference: string;
        status: OrderStatus;
        failure_reason: string | null;
        payment_status: string | null;
        total: number;
        buyer_email: string | null;
        buyer_phone: string | null;
        paid_at: string | null;
        tickets_url: string | null;
        pdf_url: string | null;
        tickets: OrderTicket[];
    };
    event: { slug: string; title: string; starts_at: string | null; ends_at: string | null; venue: string | null; address: string | null; city: string | null; is_cancelled: boolean };
};

/** Google Calendar "add event" link; dates in UTC basic format. */
function calendarUrl(event: OrderPageProps['event']): string | null {
    if (!event.starts_at) {
        return null;
    }

    const stamp = (iso: string) => new Date(iso).toISOString().replace(/[-:]/g, '').replace(/\.\d{3}/, '');
    const end = event.ends_at ?? new Date(new Date(event.starts_at).getTime() + 3 * 3600 * 1000).toISOString();
    const params = new URLSearchParams({
        action: 'TEMPLATE',
        text: event.title,
        dates: `${stamp(event.starts_at)}/${stamp(end)}`,
        location: [event.venue, event.address, event.city].filter(Boolean).join(', '),
    });

    return `https://calendar.google.com/calendar/render?${params.toString()}`;
}

/** Keeps checking the payment, and says what to do when it takes longer than usual. */
function PendingPayment() {
    const { t } = useTrans();
    const [isSlow, setIsSlow] = useState(false);
    // Each request also makes the server ask the gateway again.
    usePoll(4000, { only: ['order'] });

    useEffect(() => {
        const timer = window.setTimeout(() => setIsSlow(true), 30_000);

        return () => window.clearTimeout(timer);
    }, []);

    // Inertia does not reload for background requests after a new release, so polling would get no answers.
    useEffect(
        () =>
            router.on('location', (event) => {
                if (event.detail.versionChange) {
                    window.location.reload();
                }
            }),
        [],
    );

    return isSlow ? (
        <p className="mt-6 rounded-xl border bg-muted/40 p-4 text-sm" role="status">
            {t('This is taking longer than usual. Do not pay again. You can close this page: we keep checking and send your tickets by email and SMS once the payment is confirmed.')}
        </p>
    ) : null;
}

/**
 * Show the order after checkout. If the gateway has yet to confirm payment, keep checking
 * before showing the tickets.
 */
export default function OrderShow({ order, event }: OrderPageProps) {
    const { t, locale } = useTrans();
    const heading = event.is_cancelled ? t('This event has been cancelled') : t("You're going!");
    const isPaid = order.status === 'paid' || order.status === 'partially_refunded';
    const awaitingPayment = order.status === 'pending' && order.payment_status === 'initiated';
    const calendar = calendarUrl(event);

    const when = event.starts_at ? formatDateRange(event.starts_at, event.ends_at, locale) : null;

    if (!isPaid) {
        const failed = order.status === 'failed';
        const refunded = order.status === 'refunded';
        const title = awaitingPayment
            ? t('Confirming your payment…')
            : refunded
              ? t('This order was refunded')
              : failed
                ? t('We could not issue your tickets')
                : t('This checkout has closed');
        const message = awaitingPayment
            ? t('This usually takes a few seconds. Keep this page open.')
            : refunded
              ? t('The money is on its way back to how you paid.')
              : failed
                ? t('The tickets sold out while you were paying. Your payment is being refunded in full.')
                : t('Your hold ran out or was cancelled, so you were not charged.');
        const Icon = awaitingPayment ? Loader2 : refunded ? RotateCcw : failed ? XCircle : Clock;

        return (
            <>
                <Head title={title} />
                <div className="mx-auto max-w-lg px-4 py-14 text-center">
                    <Icon className={cn('mx-auto size-14 text-muted-foreground', awaitingPayment && 'animate-spin', failed && 'text-destructive')} aria-hidden />
                    <h1 className="mt-6 text-2xl font-bold tracking-tight">{title}</h1>
                    <p className="mt-2 text-muted-foreground">{message}</p>
                    <p className="mt-4 text-sm text-muted-foreground">
                        {event.title} · {t('Order :reference', { reference: order.reference })}
                    </p>
                    {awaitingPayment && <PendingPayment />}
                    {!awaitingPayment && (
                        <Link href={route('events.show', event.slug)} className={cn(buttonVariants({ size: 'lg' }), 'mt-8')}>
                            {t('Back to event')}
                        </Link>
                    )}
                </div>
            </>
        );
    }

    return (
        <>
            <Head title={heading} />

            <div className="mx-auto max-w-lg px-4 py-14">
                <div className="text-center">
                    <motion.div initial={{ scale: 0.6, opacity: 0 }} animate={{ scale: 1, opacity: 1 }} transition={{ type: 'spring', stiffness: 260, damping: 18 }}>
                        {event.is_cancelled ? <XCircle className="mx-auto size-16 text-destructive" aria-hidden /> : <CheckCircle2 className="mx-auto size-16 text-success" aria-hidden />}
                    </motion.div>
                    <h1 className="mt-6 text-3xl font-bold tracking-tight">{heading}</h1>
                    <p className="mt-2 text-muted-foreground">
                        {event.title}
                        {when && ` · ${when}`}
                    </p>
                    <p className="mt-1 text-sm text-muted-foreground">
                        {t('Order :reference', { reference: order.reference })}
                        {order.total > 0 && ` · ${formatMoney(order.total, { locale })}`}
                    </p>
                </div>

                <Card className="mt-8 divide-y">
                    {order.tickets.map((ticket) => (
                        <div key={ticket.ulid} className="flex items-center gap-3 p-4">
                            <span className="grid size-10 shrink-0 place-items-center rounded-lg bg-accent">
                                {ticket.seat ? <Armchair className="size-5 text-primary" aria-hidden /> : <Ticket className="size-5 text-primary" aria-hidden />}
                            </span>
                            <div className="min-w-0 flex-1">
                                <p className="font-medium">
                                    {ticket.type}
                                    {ticket.seat && <span className="text-muted-foreground"> · {ticket.seat}</span>}
                                </p>
                                <p className="truncate text-sm text-muted-foreground">
                                    <span className="font-mono font-semibold text-foreground">{ticket.number}</span> · {ticket.holder}
                                </p>
                            </div>
                            {ticket.status !== 'valid' && <Badge variant="secondary">{ticket.status === 'void' ? t('Refunded') : ticket.status}</Badge>}
                        </div>
                    ))}
                </Card>

                <p className="mt-4 text-center text-sm text-muted-foreground">
                    {event.is_cancelled
                        ? t(order.total > 0 ? 'Your tickets no longer work. The organizer refunds your ticket price.' : 'Your tickets no longer work.')
                        : t('Your tickets will be sent to :email and :phone.', { email: order.buyer_email ?? '', phone: order.buyer_phone ?? '' })}
                </p>

                <div className="mt-8 flex flex-col gap-3 sm:flex-row sm:justify-center">
                    <a href={order.tickets_url ?? route('tickets.index')} className={cn(buttonVariants({ size: 'lg' }))}>
                        <Ticket /> {t('View my tickets')}
                    </a>
                    {order.pdf_url && !event.is_cancelled && (
                        <a href={order.pdf_url} target="_blank" rel="noopener" className={cn(buttonVariants({ size: 'lg', variant: 'outline' }))}>
                            <Download /> {t('PDF')}
                        </a>
                    )}
                    {calendar && !event.is_cancelled && (
                        <a href={calendar} target="_blank" rel="noopener noreferrer" className={cn(buttonVariants({ size: 'lg', variant: 'outline' }))}>
                            <CalendarPlus /> {t('Add to calendar')}
                        </a>
                    )}
                </div>
            </div>
        </>
    );
}

OrderShow.layout = (page: ReactNode) => <PublicLayout>{page}</PublicLayout>;
