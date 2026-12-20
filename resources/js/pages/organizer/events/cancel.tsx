import { Head, Link, useForm } from '@inertiajs/react';
import { AlertTriangle, ChevronDown, Landmark } from 'lucide-react';
import { useState, type FormEvent } from 'react';
import { PayoutAccountDetails, PayoutAccountDialog, type DefaultPayoutAccount } from '@/components/organizer/payout-account-dialog';
import { PayoutCalculation, type CalculationSection } from '@/components/organizer/payout-calculation';
import { Button, buttonVariants } from '@/components/ui/button';
import { Field } from '@/components/ui/input';
import { Dialog, DialogContent } from '@/components/ui/overlay';
import { Card } from '@/components/ui/primitives';
import { useTrans } from '@/hooks/use-trans';
import OrganizerLayout from '@/layouts/organizer-layout';
import { formatDateRange } from '@/lib/dates';
import { formatMoney } from '@/lib/money';
import { cn } from '@/lib/utils';

interface Props {
    event: { ulid: string; title: string; starts_at: string; ends_at: string | null };
    tickets: number;
    youReceive: number;
    owedToBuyers: number;
    sections: CalculationSection[];
    account: DefaultPayoutAccount | null;
    accountNameSuggestion: string;
}

const MIN_REASON = 10;

/**
 * Collect the cancellation reason and payout details for admin review. The organizer is
 * responsible for returning the ticket money to buyers.
 */
export default function CancelEvent({ event, tickets, youReceive, owedToBuyers, sections, account, accountNameSuggestion }: Props) {
    const { t, locale } = useTrans();
    const form = useForm({ reason: '' });
    const [confirming, setConfirming] = useState(false);
    const [editingAccount, setEditingAccount] = useState(false);
    // Set when the organizer pressed the button before adding an account.
    const [confirmAfterAccount, setConfirmAfterAccount] = useState(false);
    const [showCalculation, setShowCalculation] = useState(false);

    const money = (paisa: number) => formatMoney(paisa, { locale });
    const needsAccount = youReceive > 0;
    const error = (form.errors as Record<string, string>).cancellation;

    /**
     * Check the cancellation reason before asking for payout details. If an account is
     * missing, resume confirmation after the organizer adds one.
     */
    const review = (submitEvent: FormEvent) => {
        submitEvent.preventDefault();
        form.clearErrors();

        if (form.data.reason.trim().length < MIN_REASON) {
            form.setError('reason', t('Write at least :count characters.', { count: MIN_REASON }));
            document.getElementById('cancel-reason')?.focus();
        } else if (needsAccount && !account) {
            setConfirmAfterAccount(true);
            setEditingAccount(true);
        } else {
            setConfirming(true);
        }
    };

    const send = () =>
        form.post(route('organizer.events.cancel', event.ulid), {
            onError: (errors) => {
                if (errors.reason) {
                    setConfirming(false);
                }
            },
        });

    const summary: [string, string | null][] = [
        [t('Event'), event.title],
        [t('You receive'), needsAccount ? money(youReceive) : null],
        [t('Sent to'), needsAccount && account ? `${account.account_name} · ${account.label}` : null],
        [t('You refund to buyers'), owedToBuyers > 0 ? money(owedToBuyers) : null],
        [t('Reason'), form.data.reason.trim()],
    ];

    return (
        <OrganizerLayout title={t('Cancel event')}>
            <Head title={t('Cancel :title', { title: event.title })} />

            <form onSubmit={review} className="grid max-w-3xl gap-6">
                <div>
                    <h2 className="text-xl font-semibold">{event.title}</h2>
                    <p className="mt-1 text-sm text-muted-foreground">{formatDateRange(event.starts_at, event.ends_at, locale)}</p>
                </div>

                <section className="rounded-xl border border-warning/50 bg-warning/10 p-5 text-sm">
                    <h3 className="flex items-center gap-2 text-base font-semibold">
                        <AlertTriangle className="size-5 shrink-0 text-warning" aria-hidden /> {t('What happens when you cancel')}
                    </h3>
                    <ol className="mt-3 grid list-decimal gap-2 pl-5">
                        <li>{t('Ticket sales stop as soon as you send the request.')}</li>
                        <li>{needsAccount ? t('We check the costs and send you the ticket money.') : t('We check the request.')}</li>
                        <li>{t('Once we confirm, the event is cancelled for good. Its tickets stop working and every buyer gets an email with your reason.')}</li>
                        {owedToBuyers > 0 && <li className="font-semibold">{t('You refund the ticket price to your buyers yourself.')}</li>}
                    </ol>
                    <p className="mt-3">{t('If we reject the request, we tell you why and the event goes back on sale.')}</p>
                </section>

                <Card className="p-5">
                    <h3 className="font-semibold">{t('The money')}</h3>
                    {needsAccount || owedToBuyers > 0 ? (
                        <>
                            <dl className="mt-4 grid gap-4 sm:grid-cols-2">
                                <div>
                                    <dt className="text-sm text-muted-foreground">{t('You receive')}</dt>
                                    <dd className="text-2xl font-bold tabular-nums">{money(youReceive)}</dd>
                                </div>
                                <div>
                                    <dt className="text-sm text-muted-foreground">{t('You refund to buyers')}</dt>
                                    <dd className="text-2xl font-bold tabular-nums">{money(owedToBuyers)}</dd>
                                </div>
                            </dl>
                            {owedToBuyers > youReceive && (
                                <p className="mt-3 text-sm">{t('You have to add :amount yourself, because of the deductions in the calculation.', { amount: money(owedToBuyers - youReceive) })}</p>
                            )}
                            <p className="mt-3 text-sm text-muted-foreground">{t('The service charge and gateway fee are not given back. Buyers are told this too.')}</p>
                            {sections.length > 0 && (
                                <>
                                    <Button type="button" variant="outline" className="mt-4" aria-expanded={showCalculation} aria-controls="calculation" onClick={() => setShowCalculation(!showCalculation)}>
                                        {t('Calculation')} <ChevronDown className={cn('transition-transform', showCalculation && 'rotate-180')} />
                                    </Button>
                                    {showCalculation && (
                                        <div id="calculation" className="mt-5 border-t pt-5">
                                            <PayoutCalculation sections={sections} />
                                        </div>
                                    )}
                                </>
                            )}
                        </>
                    ) : (
                        <p className="mt-2 text-sm text-muted-foreground">{tickets > 0 ? t('There is no money to send for this event.') : t('No paid tickets were sold, so there is no money to send or refund.')}</p>
                    )}
                </Card>

                {needsAccount && (
                    <Card className={cn('flex flex-wrap items-center justify-between gap-4 p-5', !account && 'border-warning/50 bg-warning/10')}>
                        <div className="flex min-w-0 items-start gap-3">
                            <span className={cn('grid size-10 shrink-0 place-items-center rounded-full', account ? 'bg-muted text-muted-foreground' : 'bg-warning/20 text-warning')}>
                                <Landmark className="size-5" aria-hidden />
                            </span>
                            <div className="min-w-0 text-sm">
                                <h3 className="font-semibold">{account ? t('Your payout account') : t('Add your payout account first')}</h3>
                                <p className={cn('mt-0.5', account && 'text-muted-foreground')}>
                                    {account ? t('We send the ticket money to this account.') : t('Tell us which bank, bKash or Nagad account should receive the ticket money.')}
                                </p>
                                {account && <PayoutAccountDetails details={account.details} className="mt-4" />}
                            </div>
                        </div>
                        <Button type="button" variant={account ? 'outline' : 'default'} onClick={() => setEditingAccount(true)}>
                            {account ? t('Change account') : t('Add payout account')}
                        </Button>
                    </Card>
                )}

                <Card className="p-5">
                    <Field label={t('Why are you cancelling? (buyers will see this)')} htmlFor="cancel-reason" error={form.errors.reason}>
                        <textarea
                            id="cancel-reason"
                            rows={4}
                            maxLength={1000}
                            required
                            value={form.data.reason}
                            onChange={(e) => form.setData('reason', e.target.value)}
                            className="w-full rounded-lg border border-input bg-background p-3 text-sm outline-none focus-visible:border-ring focus-visible:ring-3 focus-visible:ring-ring/25"
                        />
                    </Field>
                </Card>

                <div className="grid gap-2 sm:flex sm:justify-end">
                    <Link href={route('organizer.events.index')} className={buttonVariants({ variant: 'outline', size: 'lg' })}>
                        {t('Keep the event')}
                    </Link>
                    <Button type="submit" size="lg" variant="destructive">
                        {t('Request cancellation')}
                    </Button>
                </div>
            </form>

            <Dialog open={confirming} onOpenChange={setConfirming}>
                <DialogContent title={t('Ask us to cancel this event?')} description={t('Ticket sales stop straight away. You cannot take the request back yourself.')}>
                    <div className="grid gap-5">
                        <dl className="divide-y rounded-xl border px-4 text-sm">
                            {summary
                                .filter(([, value]) => value)
                                .map(([label, value]) => (
                                    <div key={label} className="flex items-start justify-between gap-6 py-3">
                                        <dt className="shrink-0 text-muted-foreground">{label}</dt>
                                        <dd className="min-w-0 text-right font-semibold break-words whitespace-pre-line">{value}</dd>
                                    </div>
                                ))}
                        </dl>
                        {error && (
                            <p role="alert" className="text-sm text-destructive">
                                {error}
                            </p>
                        )}
                        <div className="grid gap-2 sm:grid-cols-2">
                            <Button type="button" size="lg" variant="outline" disabled={form.processing} onClick={() => setConfirming(false)}>
                                {t('Back')}
                            </Button>
                            <Button type="button" size="lg" variant="destructive" disabled={form.processing} onClick={send}>
                                {t('Yes, request cancellation')}
                            </Button>
                        </div>
                    </div>
                </DialogContent>
            </Dialog>

            <PayoutAccountDialog
                account={account}
                accountNameSuggestion={accountNameSuggestion}
                open={editingAccount}
                onOpenChange={(open) => {
                    setEditingAccount(open);

                    if (!open) {
                        setConfirmAfterAccount(false);
                    }
                }}
                onSaved={() => setConfirming(confirmAfterAccount)}
            />
        </OrganizerLayout>
    );
}
