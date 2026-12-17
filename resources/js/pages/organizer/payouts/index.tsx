import { Head, useForm } from '@inertiajs/react';
import { Banknote, Clock, Download, Landmark, Wallet } from 'lucide-react';
import { useState, type FormEvent } from 'react';
import { PayoutAccountDialog, type DefaultPayoutAccount } from '@/components/organizer/payout-account-dialog';
import { MoneyStatusBadge } from '@/components/organizer/status-badges';
import { Button } from '@/components/ui/button';
import { Field, Input, NativeSelect } from '@/components/ui/input';
import { Dialog, DialogContent } from '@/components/ui/overlay';
import { Card, EmptyState, StatCard } from '@/components/ui/primitives';
import { useTrans } from '@/hooks/use-trans';
import OrganizerLayout from '@/layouts/organizer-layout';
import { formatEventDate } from '@/lib/dates';
import { formatMoney } from '@/lib/money';
import { cn } from '@/lib/utils';

interface Props {
    summary: { balance: number; held: number; in_payout: number; available: number };
    schedule: { delay_days: number; weekly: boolean; reserve_percent: number; minimum: number };
    accounts: { id: number; label: string }[];
    defaultAccount: DefaultPayoutAccount | null;
    accountNameSuggestion: string;
    hasOpenRequest: boolean;
    settlements: { ulid: string; event: string | null; period_end: string; gross: number; deductions: number; net: number; status: string }[];
    payouts: { ulid: string; amount: number; account: string | null; status: string; reference: string | null; failure_reason: string | null; requested: boolean; created_at: string; paid_at: string | null }[];
    ledger: { id: number; type: string; description: string | null; amount: number; balance_after: number; created_at: string }[];
}

function RequestPayoutDialog({ summary, schedule, accounts, open, onOpenChange }: Pick<Props, 'summary' | 'schedule' | 'accounts'> & { open: boolean; onOpenChange: (open: boolean) => void }) {
    const { t, locale } = useTrans();
    const form = useForm({ payout_account_id: String(accounts[0]?.id ?? ''), amount: (summary.available / 100).toFixed(2) });

    const submit = (e: FormEvent) => {
        e.preventDefault();
        form.post(route('organizer.payouts.store'), { preserveScroll: true, onSuccess: () => onOpenChange(false) });
    };

    return (
        <Dialog open={open} onOpenChange={onOpenChange}>
            <DialogContent title={t('Request a payout')} description={t('Available now: :amount', { amount: formatMoney(summary.available, { locale }) })}>
                <form onSubmit={submit} className="grid gap-4">
                    <Field label={t('Send to')} htmlFor="payout-account" error={form.errors.payout_account_id}>
                        <NativeSelect id="payout-account" value={form.data.payout_account_id} onChange={(e) => form.setData('payout_account_id', e.target.value)}>
                            {accounts.map((account) => (
                                <option key={account.id} value={account.id}>
                                    {account.label}
                                </option>
                            ))}
                        </NativeSelect>
                    </Field>
                    <Field label={t('Amount in taka')} htmlFor="payout-amount" hint={t('Minimum :amount', { amount: formatMoney(schedule.minimum, { locale }) })} error={form.errors.amount}>
                        <Input id="payout-amount" inputMode="decimal" required value={form.data.amount} onChange={(e) => form.setData('amount', e.target.value)} />
                    </Field>
                    <Button type="submit" size="lg" disabled={form.processing}>
                        <Banknote /> {t('Request payout')}
                    </Button>
                </form>
            </DialogContent>
        </Dialog>
    );
}

export default function PayoutsIndex({ summary, schedule, accounts, defaultAccount, accountNameSuggestion, hasOpenRequest, settlements, payouts, ledger }: Props) {
    const { t, locale } = useTrans();
    const [requesting, setRequesting] = useState(false);
    const [editingAccount, setEditingAccount] = useState(false);
    const money = (paisa: number) => formatMoney(paisa, { locale });
    const canRequest = accounts.length > 0 && !hasOpenRequest && summary.available >= schedule.minimum;
    const ledgerLabel: Record<string, string> = {
        sale: t('Sale'),
        platform_fee: t('Platform fee'),
        gateway_fee: t('Payment processing'),
        vat: t('VAT'),
        addon: t('Add-on'),
        refund: t('Refund'),
        payout: t('Payout'),
        adjustment: t('Adjustment'),
    };

    return (
        <OrganizerLayout title={t('Payouts')}>
            <Head title={t('Payouts')} />

            <div className="grid gap-6">
                <div className="grid grid-cols-2 gap-3 sm:gap-4 lg:grid-cols-4">
                    <StatCard label={t('Available to pay out')} value={money(summary.available)} icon={<Wallet />} />
                    <StatCard label={t('Waiting for events to settle')} value={money(summary.held)} icon={<Clock />} />
                    <StatCard label={t('Payouts on the way')} value={money(summary.in_payout)} icon={<Banknote />} />
                    <StatCard label={t('Total balance')} value={money(summary.balance)} icon={<Landmark />} />
                </div>

                <Card className="flex flex-wrap items-center justify-between gap-4 p-5">
                    <div className="max-w-2xl text-sm">
                        <p className="font-semibold">
                            {schedule.weekly
                                ? t('Weekly payouts: request your sales any time, less a :percent% reserve until each event settles.', { percent: schedule.reserve_percent })
                                : t('Each event settles :days days after it ends. We send the payout once our finance team approves it.', { days: schedule.delay_days })}
                        </p>
                        <p className="mt-1 text-muted-foreground">
                            {defaultAccount === null
                                ? t('Add a payout account to receive money.')
                                : hasOpenRequest
                                  ? t('Your payout request is being processed.')
                                  : defaultAccount.verified
                                    ? t('Payouts go to :account.', { account: defaultAccount.display_hint })
                                    : t('We are checking your payout account :account.', { account: defaultAccount.display_hint })}
                        </p>
                    </div>
                    <div className="flex flex-wrap gap-2">
                        <Button variant={defaultAccount ? 'outline' : 'default'} onClick={() => setEditingAccount(true)}>
                            <Landmark /> {defaultAccount ? t('Change payout account') : t('Add payout account')}
                        </Button>
                        {defaultAccount && (
                            <Button disabled={!canRequest} onClick={() => setRequesting(true)}>
                                <Banknote /> {t('Request payout')}
                            </Button>
                        )}
                    </div>
                </Card>

                <Card className="overflow-hidden">
                    <h2 className="p-5 pb-3 font-semibold">{t('Settlements')}</h2>
                    {settlements.length === 0 ? (
                        <p className="px-5 pb-5 text-sm text-muted-foreground">{t('A statement appears here for each event once it settles.')}</p>
                    ) : (
                        <div className="overflow-x-auto">
                            <table className="w-full min-w-[40rem] text-sm">
                                <thead className="border-y bg-muted/40 text-left text-muted-foreground">
                                    <tr>
                                        <th scope="col" className="px-5 py-2.5 font-medium">{t('Event')}</th>
                                        <th scope="col" className="px-5 py-2.5 text-right font-medium">{t('Ticket sales')}</th>
                                        <th scope="col" className="px-5 py-2.5 text-right font-medium">{t('Fees, VAT and refunds')}</th>
                                        <th scope="col" className="px-5 py-2.5 text-right font-medium">{t('Net')}</th>
                                        <th scope="col" className="px-5 py-2.5 font-medium">{t('Status')}</th>
                                        <th scope="col" className="px-5 py-2.5">
                                            <span className="sr-only">{t('Statement')}</span>
                                        </th>
                                    </tr>
                                </thead>
                                <tbody className="divide-y">
                                    {settlements.map((settlement) => (
                                        <tr key={settlement.ulid}>
                                            <td className="px-5 py-3">
                                                {settlement.event ?? '—'}
                                                <span className="block text-xs text-muted-foreground">{t('Up to :date', { date: formatEventDate(settlement.period_end, locale) })}</span>
                                            </td>
                                            <td className="px-5 py-3 text-right tabular-nums">{money(settlement.gross)}</td>
                                            <td className="px-5 py-3 text-right text-muted-foreground tabular-nums">−{money(settlement.deductions)}</td>
                                            <td className="px-5 py-3 text-right font-semibold tabular-nums">{money(settlement.net)}</td>
                                            <td className="px-5 py-3">
                                                <MoneyStatusBadge status={settlement.status} />
                                            </td>
                                            <td className="px-5 py-3 text-right">
                                                <a href={route('organizer.settlements.statement', settlement.ulid)} className="inline-flex items-center gap-1 text-sm font-medium text-primary hover:underline">
                                                    <Download className="size-4" aria-hidden /> {t('PDF')}
                                                </a>
                                            </td>
                                        </tr>
                                    ))}
                                </tbody>
                            </table>
                        </div>
                    )}
                </Card>

                <div className="grid gap-6 lg:grid-cols-2">
                    <Card className="p-5">
                        <h2 className="mb-3 font-semibold">{t('Payout history')}</h2>
                        {payouts.length === 0 ? (
                            <EmptyState icon={<Banknote />} title={t('No payouts yet')} />
                        ) : (
                            <ul className="divide-y text-sm">
                                {payouts.map((payout) => (
                                    <li key={payout.ulid} className="flex flex-wrap items-center gap-3 py-2.5">
                                        <div className="min-w-0 flex-1">
                                            <p className="font-medium tabular-nums">{money(payout.amount)}</p>
                                            <p className="truncate text-xs text-muted-foreground">
                                                {payout.account}
                                                {payout.requested && ` · ${t('Requested')}`}
                                                {payout.reference && ` · ${payout.reference}`}
                                            </p>
                                            {payout.failure_reason && <p className="text-xs text-destructive">{payout.failure_reason}</p>}
                                        </div>
                                        <MoneyStatusBadge status={payout.status} />
                                        <span className="text-muted-foreground">{formatEventDate(payout.paid_at ?? payout.created_at, locale)}</span>
                                    </li>
                                ))}
                            </ul>
                        )}
                    </Card>

                    <Card className="p-5">
                        <h2 className="mb-3 font-semibold">{t('Recent activity')}</h2>
                        {ledger.length === 0 ? (
                            <p className="text-sm text-muted-foreground">{t('Sales, fees, refunds and payouts are listed here.')}</p>
                        ) : (
                            <ul className="divide-y text-sm">
                                {ledger.map((entry) => (
                                    <li key={entry.id} className="flex items-center gap-3 py-2">
                                        <div className="min-w-0 flex-1">
                                            <p className="truncate">{ledgerLabel[entry.type] ?? entry.type}</p>
                                            <p className="truncate text-xs text-muted-foreground">{entry.description}</p>
                                        </div>
                                        <span className={cn('tabular-nums', entry.amount >= 0 ? 'text-success' : 'text-muted-foreground')}>
                                            {entry.amount >= 0 ? '+' : '−'}
                                            {money(Math.abs(entry.amount))}
                                        </span>
                                    </li>
                                ))}
                            </ul>
                        )}
                    </Card>
                </div>
            </div>

            <PayoutAccountDialog account={defaultAccount} accountNameSuggestion={accountNameSuggestion} open={editingAccount} onOpenChange={setEditingAccount} />
            {canRequest && <RequestPayoutDialog summary={summary} schedule={schedule} accounts={accounts} open={requesting} onOpenChange={setRequesting} />}
        </OrganizerLayout>
    );
}
