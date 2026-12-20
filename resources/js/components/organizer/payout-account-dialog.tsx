import { useForm } from '@inertiajs/react';
import { Landmark, Smartphone } from 'lucide-react';
import { useState, type FormEvent } from 'react';
import { Button } from '@/components/ui/button';
import { Field, Input } from '@/components/ui/input';
import { Dialog, DialogContent } from '@/components/ui/overlay';
import { useTrans } from '@/hooks/use-trans';
import { cn } from '@/lib/utils';

export interface DefaultPayoutAccount {
    type: 'bank' | 'bkash' | 'nagad';
    account_name: string;
    /** One line with the full number, e.g. "bKash 01712345678". */
    label: string;
    details: { label: string; value: string }[];
}

/** The account's details, each with its name. */
export function PayoutAccountDetails({ details, className }: { details: DefaultPayoutAccount['details']; className?: string }) {
    return (
        <dl className={cn('grid gap-x-8 gap-y-3 text-sm sm:grid-cols-2', className)}>
            {details.map(({ label, value }) => (
                <div key={label} className="min-w-0">
                    <dt className="text-xs text-muted-foreground">{label}</dt>
                    <dd className="font-semibold break-words tabular-nums">{value}</dd>
                </div>
            ))}
        </dl>
    );
}

interface Props {
    account: DefaultPayoutAccount | null;
    accountNameSuggestion: string;
    open: boolean;
    onOpenChange: (open: boolean) => void;
    /** Runs once a new account is saved, e.g. to go on to the payout request. */
    onSaved?: () => void;
}

/**
 * Check the bank or wallet details before asking for confirmation. After saving, the
 * caller can continue a pending payout request.
 */
export function PayoutAccountDialog({ account, accountNameSuggestion, open, onOpenChange, onSaved }: Props) {
    const { t } = useTrans();
    const form = useForm({
        type: account?.type ?? 'bkash',
        account_name: account?.account_name ?? accountNameSuggestion,
        bank_name: '',
        branch: '',
        account_number: '',
        routing_number: '',
        wallet_number: '',
    });

    const [confirming, setConfirming] = useState(false);

    // First check the form, then ask: a wrong number here sends real money to the wrong place.
    const review = (event: FormEvent) => {
        event.preventDefault();
        form.clearErrors();
        setConfirming(true);
    };

    const changeOpen = (next: boolean) => {
        setConfirming(false);
        onOpenChange(next);
    };

    /**
     * Resume the payout request only after the account is saved. Bring the form back into
     * view if the server rejects the details.
     */
    const save = () => {
        form.post(route('organizer.payouts.account.store'), {
            preserveScroll: true,
            onSuccess: () => {
                form.reset('bank_name', 'branch', 'account_number', 'routing_number', 'wallet_number');
                changeOpen(false);
                onSaved?.();
            },
            onError: () => setConfirming(false),
        });
    };

    const types = [
        { value: 'bkash', label: 'bKash', icon: Smartphone },
        { value: 'nagad', label: 'Nagad', icon: Smartphone },
        { value: 'bank', label: t('Bank account'), icon: Landmark },
    ] as const;

    const typeLabel = types.find((type) => type.value === form.data.type)?.label;
    const details: [string, string][] = [
        [t('Account type'), typeLabel ?? ''],
        [t('Account holder name'), form.data.account_name],
        ...(form.data.type === 'bank'
            ? ([
                  [t('Bank name'), form.data.bank_name],
                  [t('Branch'), form.data.branch],
                  [t('Account number'), form.data.account_number],
                  [t('Routing number'), form.data.routing_number],
              ] as [string, string][])
            : ([[t('Wallet number'), form.data.wallet_number]] as [string, string][])),
    ];

    if (confirming) {
        return (
            <Dialog open={open} onOpenChange={changeOpen}>
                <DialogContent title={t('Send your payouts to this account?')} description={t('Check every digit. Money sent to a wrong account may not come back.')}>
                    <div className="grid gap-5 text-sm">
                        <dl className="divide-y rounded-xl border px-4">
                            {details.map(([label, value]) => (
                                <div key={label} className="flex items-start justify-between gap-6 py-2.5">
                                    <dt className="shrink-0 text-muted-foreground">{label}</dt>
                                    <dd className="min-w-0 text-right font-semibold break-words">{value}</dd>
                                </div>
                            ))}
                        </dl>
                        <p className="text-muted-foreground">
                            {account
                                ? t('It replaces :account, also for a payout that is under review.', { account: account.label })
                                : t('You can change it later.')}
                        </p>
                        <div className="grid gap-2 sm:grid-cols-2">
                            <Button type="button" size="lg" variant="outline" disabled={form.processing} onClick={() => setConfirming(false)}>
                                {t('Back')}
                            </Button>
                            <Button type="button" size="lg" disabled={form.processing} onClick={save}>
                                {t('Yes, save account')}
                            </Button>
                        </div>
                    </div>
                </DialogContent>
            </Dialog>
        );
    }

    return (
        <Dialog open={open} onOpenChange={changeOpen}>
            <DialogContent title={t('Where should we send your money?')} description={t('We send each event’s payout here after you request it.')}>
                <form onSubmit={review} className="grid gap-5">
                    {account && (
                        <section className="rounded-xl bg-muted p-4">
                            <h3 className="text-sm font-semibold">{t('Your current account')}</h3>
                            <PayoutAccountDetails details={account.details} className="mt-3" />
                            <p className="mt-3 border-t pt-3 text-xs text-muted-foreground">{t('Fill in the form below to replace it with a new account.')}</p>
                        </section>
                    )}
                    <div className="grid gap-4">
                        <fieldset>
                            <legend className="mb-2 text-sm font-medium">{t('Account type')}</legend>
                            <div className="grid grid-cols-3 gap-2">
                                {types.map(({ value, label, icon: Icon }) => (
                                    <label
                                        key={value}
                                        className={cn(
                                            'flex cursor-pointer flex-col items-center gap-1.5 rounded-xl border p-3 text-sm font-medium transition-colors has-focus-visible:ring-3 has-focus-visible:ring-ring/25',
                                            form.data.type === value ? 'border-primary bg-primary/5 text-primary' : 'hover:bg-muted/50',
                                        )}
                                    >
                                        <input type="radio" name="payout_account_type" value={value} checked={form.data.type === value} onChange={() => form.setData('type', value)} className="sr-only" />
                                        <Icon className="size-5" aria-hidden />
                                        {label}
                                    </label>
                                ))}
                            </div>
                        </fieldset>
                        <Field label={t('Account holder name')} htmlFor="account_name" error={form.errors.account_name}>
                            <Input id="account_name" value={form.data.account_name} onChange={(event) => form.setData('account_name', event.target.value)} required />
                        </Field>
                        {form.data.type === 'bank' ? (
                            <div className="grid gap-5 sm:grid-cols-2">
                                <Field label={t('Bank name')} htmlFor="bank_name" error={form.errors.bank_name}>
                                    <Input id="bank_name" value={form.data.bank_name} onChange={(event) => form.setData('bank_name', event.target.value)} required />
                                </Field>
                                <Field label={t('Branch')} htmlFor="branch" error={form.errors.branch}>
                                    <Input id="branch" value={form.data.branch} onChange={(event) => form.setData('branch', event.target.value)} required />
                                </Field>
                                <Field label={t('Account number')} htmlFor="account_number" error={form.errors.account_number}>
                                    <Input id="account_number" inputMode="numeric" value={form.data.account_number} onChange={(event) => form.setData('account_number', event.target.value.replace(/\D/g, ''))} required />
                                </Field>
                                <Field label={t('Routing number')} htmlFor="routing_number" error={form.errors.routing_number} hint={t('9 digits')}>
                                    <Input id="routing_number" inputMode="numeric" value={form.data.routing_number} onChange={(event) => form.setData('routing_number', event.target.value.replace(/\D/g, '').slice(0, 9))} required />
                                </Field>
                            </div>
                        ) : (
                            <Field label={t(':wallet number (merchant or personal)', { wallet: form.data.type === 'bkash' ? 'bKash' : 'Nagad' })} htmlFor="wallet_number" error={form.errors.wallet_number}>
                                <Input id="wallet_number" type="tel" inputMode="tel" placeholder="01712 345678" value={form.data.wallet_number} onChange={(event) => form.setData('wallet_number', event.target.value)} required />
                            </Field>
                        )}
                        <p className="text-xs text-muted-foreground">{t('Account details are encrypted and only used for payouts.')}</p>
                    </div>
                    <Button type="submit" size="lg">
                        {t('Continue')}
                    </Button>
                </form>
            </DialogContent>
        </Dialog>
    );
}
