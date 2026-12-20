import { Head, Link, useForm } from '@inertiajs/react';
import { AlertTriangle, Banknote, CheckCircle2, ChevronDown, Clock, Download, FileText, Hourglass, Landmark, Wallet, XCircle } from 'lucide-react';
import { useState, type FormEvent } from 'react';
import { PayoutAccountDetails, PayoutAccountDialog, type DefaultPayoutAccount } from '@/components/organizer/payout-account-dialog';
import { PayoutCalculation, type CalculationSection } from '@/components/organizer/payout-calculation';
import { Pagination, type Paginated } from '@/components/pagination';
import { Button } from '@/components/ui/button';
import { Field } from '@/components/ui/input';
import { Dialog, DialogContent } from '@/components/ui/overlay';
import { Badge, Card, EmptyState, StatCard } from '@/components/ui/primitives';
import { useTrans } from '@/hooks/use-trans';
import OrganizerLayout from '@/layouts/organizer-layout';
import { formatEventDate } from '@/lib/dates';
import { formatMoney } from '@/lib/money';
import { cn } from '@/lib/utils';

type PayoutState = 'not_requested' | 'requested' | 'rejected' | 'paid' | 'nothing_due' | 'cancellation_requested' | 'cancellation_rejected' | 'cancelled';

interface Breakdown {
    payable: number;
    sections: CalculationSection[];
}

interface PayoutRecord {
    ulid: string;
    amount: number;
    status: string;
    /** Asks to cancel the event; the note is the reason buyers see. */
    is_cancellation: boolean;
    account: string | null;
    requested: boolean;
    created_at: string;
    answered_at: string | null;
    note: string | null;
    reference: string | null;
    remarks: string | null;
    has_proof: boolean;
    settlement: string | null;
}

interface PayoutEvent {
    ulid: string;
    title: string;
    ended_at: string;
    state: PayoutState;
    can_request: boolean;
    /** Ticket prices the organizer refunds because the event is cancelled. */
    owed_to_buyers: number;
    breakdown: Breakdown | null;
    payouts: PayoutRecord[];
}

interface Props {
    summary: { balance: number; held: number; in_payout: number; available: number; paid: number };
    account: DefaultPayoutAccount | null;
    accountNameSuggestion: string;
    isVerified: boolean;
    events: Paginated<PayoutEvent>;
}

function StateBadge({ state }: { state: PayoutState }) {
    const { t } = useTrans();
    const map = {
        not_requested: [t('Ready to request'), 'accent'],
        requested: [t('Under review'), 'warning'],
        rejected: [t('Rejected'), 'destructive'],
        paid: [t('Paid'), 'success'],
        nothing_due: [t('Nothing due'), 'secondary'],
        cancellation_requested: [t('Cancellation under review'), 'warning'],
        cancellation_rejected: [t('Cancellation rejected'), 'destructive'],
        cancelled: [t('Cancelled'), 'secondary'],
    } as const;
    const [label, variant] = map[state];

    return <Badge variant={variant}>{label}</Badge>;
}

function RequestDialog({ event, account, onClose }: { event: PayoutEvent | null; account: DefaultPayoutAccount; onClose: () => void }) {
    const { t, locale } = useTrans();
    const form = useForm({ note: '' });
    // Keeps the figures on screen while the dialog fades out.
    const [shown, setShown] = useState(event);

    if (event && event !== shown) {
        setShown(event);
    }

    const error = (form.errors as Record<string, string>).payout;

    const submit = (submitEvent: FormEvent) => {
        submitEvent.preventDefault();

        if (event) {
            form.post(route('organizer.payouts.store', event.ulid), {
                preserveScroll: true,
                onSuccess: () => {
                    form.reset();
                    onClose();
                },
            });
        }
    };

    return (
        <Dialog
            open={event !== null}
            onOpenChange={(open) => {
                if (!open) {
                    form.clearErrors();
                    onClose();
                }
            }}
        >
            <DialogContent title={t('Request this payout?')} description={shown?.title}>
                <form onSubmit={submit} className="grid gap-5">
                    <div className="rounded-xl bg-muted/60 p-4">
                        <p className="text-sm text-muted-foreground">{t('You receive')}</p>
                        <p className="text-2xl font-bold tabular-nums">{formatMoney(shown?.breakdown?.payable ?? 0, { locale })}</p>
                        <p className="mt-2 flex items-center gap-1.5 text-sm">
                            <Landmark className="size-4 shrink-0 text-muted-foreground" aria-hidden />
                            {account.account_name} · {account.label}
                        </p>
                    </div>
                    <Field label={t('Note for our team (optional)')} htmlFor="payout-note" error={form.errors.note}>
                        <textarea
                            id="payout-note"
                            rows={3}
                            maxLength={1000}
                            value={form.data.note}
                            onChange={(e) => form.setData('note', e.target.value)}
                            className="w-full rounded-lg border border-input bg-background p-3 text-sm outline-none focus-visible:border-ring focus-visible:ring-3 focus-visible:ring-ring/25"
                        />
                    </Field>
                    <p className="text-sm text-muted-foreground">{t('We check the figures, send the money and share the transaction copy here and by email.')}</p>
                    {error && (
                        <p role="alert" className="text-sm text-destructive">
                            {error}
                        </p>
                    )}
                    <div className="grid gap-2 sm:grid-cols-2">
                        <Button type="button" size="lg" variant="outline" disabled={form.processing} onClick={onClose}>
                            {t('Cancel')}
                        </Button>
                        <Button type="submit" size="lg" disabled={form.processing}>
                            {t('Yes, request payout')}
                        </Button>
                    </div>
                </form>
            </DialogContent>
        </Dialog>
    );
}

/** One request or payment and its answer. */
function PayoutEntry({ payout }: { payout: PayoutRecord }) {
    const { t, locale } = useTrans();
    const money = formatMoney(payout.amount, { locale });
    const date = (value: string) => formatEventDate(value, locale);

    if (payout.status === 'paid') {
        return (
            <li className="rounded-xl border border-success/30 bg-success/5 p-4 text-sm">
                <p className="flex items-center gap-2 font-semibold">
                    <CheckCircle2 className="size-4 shrink-0 text-success" aria-hidden /> {payout.is_cancellation && payout.amount === 0
                        ? t('Cancelled on :date', { date: date(payout.answered_at ?? payout.created_at) })
                        : t(':amount paid on :date', { amount: money, date: date(payout.answered_at ?? payout.created_at) })}
                </p>
                {payout.amount > 0 && <p className="mt-1 text-muted-foreground">
                    {payout.account && <>{t('Sent to :account', { account: payout.account })} · </>}
                    {t('Reference')}: <span className="font-mono text-foreground">{payout.reference}</span>
                </p>}
                {payout.is_cancellation && payout.note && <p className="mt-2 whitespace-pre-line">{t('Reason: :reason', { reason: payout.note })}</p>}
                {payout.remarks && <p className="mt-2 whitespace-pre-line">{payout.remarks}</p>}
                <div className="mt-3 flex flex-wrap gap-x-5 gap-y-2 font-medium text-primary">
                    {payout.has_proof && (
                        <a href={route('organizer.payouts.proof', payout.ulid)} target="_blank" rel="noreferrer" className="inline-flex items-center gap-1.5 hover:underline">
                            <FileText className="size-4" aria-hidden /> {t('Transaction copy')}
                        </a>
                    )}
                    {payout.settlement && (
                        <a href={route('organizer.settlements.statement', payout.settlement)} className="inline-flex items-center gap-1.5 hover:underline">
                            <Download className="size-4" aria-hidden /> {t('Statement (PDF)')}
                        </a>
                    )}
                </div>
            </li>
        );
    }

    if (payout.status === 'rejected') {
        return (
            <li className="rounded-xl border border-destructive/30 bg-destructive/5 p-4 text-sm">
                <p className="flex items-center gap-2 font-semibold">
                    <XCircle className="size-4 shrink-0 text-destructive" aria-hidden /> {' '}
                    {t(payout.is_cancellation ? 'Cancellation rejected on :date' : 'Request rejected on :date', { date: date(payout.answered_at ?? payout.created_at) })}
                </p>
                <p className="mt-2 whitespace-pre-line">{payout.remarks}</p>
            </li>
        );
    }

    return (
        <li className="rounded-xl border border-warning/40 bg-warning/5 p-4 text-sm">
            <p className="flex items-center gap-2 font-semibold">
                <Hourglass className="size-4 shrink-0 text-warning" aria-hidden /> {' '}
                {t(payout.is_cancellation ? 'Cancellation requested on :date' : 'Requested on :date', { date: date(payout.created_at) })}
            </p>
            <p className="mt-1 text-muted-foreground">
                {payout.is_cancellation ? t('Ticket sales have stopped. You will get an email once we confirm or reject it.') : t('We are reviewing it. You will get an email with our answer.')}
                {payout.account && payout.amount > 0 && ` ${t('It will go to :account.', { account: payout.account })}`}
            </p>
            {payout.note && <p className="mt-2 whitespace-pre-line">{payout.is_cancellation ? t('Reason: :reason', { reason: payout.note }) : payout.note}</p>}
        </li>
    );
}

function EventCard({ event, hasAccount, isVerified, onRequest }: { event: PayoutEvent; hasAccount: boolean; isVerified: boolean; onRequest: () => void }) {
    const { t, locale } = useTrans();
    const [open, setOpen] = useState(false);
    const paid = event.payouts.filter((payout) => payout.status === 'paid').reduce((sum, payout) => sum + payout.amount, 0);
    const isPaidOut = event.state === 'paid' || event.state === 'cancelled';
    const amount = isPaidOut ? paid : Math.max(0, event.breakdown?.payable ?? 0);
    const isOff = event.state === 'cancelled' || event.state === 'cancellation_requested' || event.state === 'cancellation_rejected';
    const panelId = `payout-${event.ulid}`;

    return (
        <Card className="overflow-hidden">
            <div className="flex flex-wrap items-center gap-x-6 gap-y-4 p-5">
                <div className="min-w-0 flex-1 basis-60">
                    <div className="flex flex-wrap items-center gap-2">
                        <h3 className="font-semibold">{event.title}</h3>
                        <StateBadge state={event.state} />
                    </div>
                    <p className="mt-1 text-sm text-muted-foreground">{t(isOff ? 'Event date: :date' : 'Ended :date', { date: formatEventDate(event.ended_at, locale) })}</p>
                </div>
                <div className="sm:text-right">
                    <p className="text-xs text-muted-foreground">{isPaidOut ? t('Paid to you') : t('You receive')}</p>
                    <p className="text-xl font-bold tabular-nums">{formatMoney(amount, { locale })}</p>
                </div>
                <div className="flex w-full flex-wrap gap-2 sm:w-auto">
                    {event.can_request && (
                        <Button disabled={!isVerified} aria-describedby={isVerified && hasAccount ? undefined : `${panelId}-note`} onClick={onRequest}>
                            <Banknote /> {event.state === 'rejected' ? t('Request again') : t('Request payout')}
                        </Button>
                    )}
                    {event.breakdown && (
                        <Button variant="outline" aria-expanded={open} aria-controls={panelId} onClick={() => setOpen(!open)}>
                            {t('Calculation')} <ChevronDown className={cn('transition-transform', open && 'rotate-180')} />
                        </Button>
                    )}
                </div>
            </div>
            {event.can_request && !(isVerified && hasAccount) && (
                <p id={`${panelId}-note`} className="flex items-start gap-2 border-t border-warning/30 bg-warning/10 px-5 py-3 text-sm">
                    <AlertTriangle className="mt-0.5 size-4 shrink-0 text-warning" aria-hidden />
                    {isVerified
                        ? t('You have not added a payout account yet. Press the button and we will ask for it first.')
                        : t('You can request this once your organization is verified.')}
                </p>
            )}
            {event.owed_to_buyers > 0 && (
                <p className="mx-5 mb-4 flex items-start gap-2 rounded-xl border border-warning/40 bg-warning/10 p-4 text-sm">
                    <AlertTriangle className="mt-0.5 size-4 shrink-0 text-warning" aria-hidden />
                    <span>
                        {event.state === 'cancelled'
                            ? t('Refund your buyers :amount in ticket prices.', { amount: formatMoney(event.owed_to_buyers, { locale }) })
                            : t('Once it is cancelled, you refund your buyers :amount in ticket prices.', { amount: formatMoney(event.owed_to_buyers, { locale }) })}{' '}
                        <Link href={route('organizer.orders.index', { event: event.ulid })} className="font-medium text-primary hover:underline">
                            {t('See the buyers')}
                        </Link>
                    </span>
                </p>
            )}
            {event.payouts.length > 0 && (
                <ul className={cn('grid gap-3 px-5 pb-5', event.can_request && !(isVerified && hasAccount) && 'pt-5')}>
                    {event.payouts.map((payout) => (
                        <PayoutEntry key={payout.ulid} payout={payout} />
                    ))}
                </ul>
            )}
            {open && event.breakdown && (
                <div id={panelId} className="border-t bg-muted/30 p-5">
                    <PayoutCalculation sections={event.breakdown.sections} pdfFor={event.ulid} />
                </div>
            )}
        </Card>
    );
}

/**
 * Show how each event's payout was calculated and track the organizer's requests through
 * review and payment.
 */
export default function PayoutsIndex({ summary, account, accountNameSuggestion, isVerified, events }: Props) {
    const { t, locale } = useTrans();
    const [requesting, setRequesting] = useState<PayoutEvent | null>(null);
    const [editingAccount, setEditingAccount] = useState(false);
    // The event whose request is waiting for the organizer to add an account.
    const [requestAfterAccount, setRequestAfterAccount] = useState<PayoutEvent | null>(null);
    const money = (paisa: number) => formatMoney(paisa, { locale });

    /**
     * Remember which event the organizer selected while they add a payout account so the
     * request can resume for the same event.
     */
    const startRequest = (event: PayoutEvent) => {
        if (account) {
            setRequesting(event);
        } else {
            setRequestAfterAccount(event);
            setEditingAccount(true);
        }
    };

    return (
        <OrganizerLayout title={t('Payouts')}>
            <Head title={t('Payouts')} />

            <div className="grid max-w-6xl gap-6">
                <div className="grid grid-cols-2 gap-3 sm:gap-4 lg:grid-cols-4">
                    <StatCard label={t('Ready to request')} value={money(summary.available)} icon={<Wallet />} />
                    <StatCard label={t('Under review')} value={money(summary.in_payout)} icon={<Hourglass />} />
                    <StatCard label={t('From events still to come')} value={money(summary.held)} icon={<Clock />} />
                    <StatCard label={t('Paid to you so far')} value={money(summary.paid)} icon={<CheckCircle2 />} />
                </div>

                <Card className={cn('flex flex-wrap items-center justify-between gap-4 p-5', !account && 'border-warning/50 bg-warning/10')}>
                    <div className="flex min-w-0 items-start gap-3">
                        <span className={cn('grid size-10 shrink-0 place-items-center rounded-full', account ? 'bg-muted text-muted-foreground' : 'bg-warning/20 text-warning')}>
                            <Landmark className="size-5" aria-hidden />
                        </span>
                        <div className="min-w-0 text-sm">
                            <p className={cn('font-semibold', !account && 'text-base')}>{account ? t('Your payout account') : t('Add your payout account first')}</p>
                            <p className={cn('mt-0.5', account && 'text-muted-foreground')}>
                                {account ? t('Your payouts are sent to this account.') : t('Tell us which bank, bKash or Nagad account should receive your money. Without it you cannot request a payout.')}
                            </p>
                            {account && <PayoutAccountDetails details={account.details} className="mt-4 lg:grid-cols-3" />}
                        </div>
                    </div>
                    <Button variant={account ? 'outline' : 'default'} onClick={() => setEditingAccount(true)}>
                        {account ? t('Change account') : t('Add payout account')}
                    </Button>
                </Card>

                {!isVerified && (
                    <p className="flex items-start gap-2 rounded-xl border border-warning/40 bg-warning/10 p-4 text-sm">
                        <AlertTriangle className="mt-0.5 size-4 shrink-0 text-warning" aria-hidden />
                        {t('We are still checking your documents. You can request payouts once your organization is verified.')}
                    </p>
                )}

                <section className="grid gap-4">
                    <div>
                        <h2 className="text-lg font-semibold">{t('Finished and cancelled events')}</h2>
                        <p className="text-sm text-muted-foreground">{t('Once an event has ended, request its payout here. We review every request before sending the money.')}</p>
                    </div>
                    {events.data.length === 0 ? (
                        <EmptyState icon={<Banknote />} title={t('Nothing here yet')} body={t('When an event with ticket sales ends, or you ask to cancel one, it appears here.')} />
                    ) : (
                        events.data.map((event) => <EventCard key={event.ulid} event={event} hasAccount={account !== null} isVerified={isVerified} onRequest={() => startRequest(event)} />)
                    )}
                    <Pagination page={events} />
                </section>
            </div>

            <PayoutAccountDialog account={account} accountNameSuggestion={accountNameSuggestion} open={editingAccount}
                onOpenChange={(open) => {
                    setEditingAccount(open);

                    if (!open) {
                        setRequestAfterAccount(null);
                    }
                }}
                onSaved={() => setRequesting(requestAfterAccount)}
            />
            {account && <RequestDialog event={requesting} account={account} onClose={() => setRequesting(null)} />}
        </OrganizerLayout>
    );
}
