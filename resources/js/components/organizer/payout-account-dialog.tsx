import { useForm } from '@inertiajs/react';
import { Landmark, Smartphone } from 'lucide-react';
import type { FormEvent } from 'react';
import { Button } from '@/components/ui/button';
import { Field, Input } from '@/components/ui/input';
import { Dialog, DialogContent } from '@/components/ui/overlay';
import { useTrans } from '@/hooks/use-trans';
import { cn } from '@/lib/utils';

export interface DefaultPayoutAccount {
    type: 'bank' | 'bkash' | 'nagad';
    account_name: string;
    display_hint: string;
    verified: boolean;
}

interface Props {
    account: DefaultPayoutAccount | null;
    accountNameSuggestion: string;
    open: boolean;
    onOpenChange: (open: boolean) => void;
}

export function PayoutAccountDialog({ account, accountNameSuggestion, open, onOpenChange }: Props) {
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

    const submit = (event: FormEvent) => {
        event.preventDefault();
        form.post(route('organizer.payouts.account.store'), {
            preserveScroll: true,
            onSuccess: () => {
                form.reset('bank_name', 'branch', 'account_number', 'routing_number', 'wallet_number');
                onOpenChange(false);
            },
        });
    };

    const types = [
        { value: 'bkash', label: 'bKash', icon: Smartphone },
        { value: 'nagad', label: 'Nagad', icon: Smartphone },
        { value: 'bank', label: t('Bank account'), icon: Landmark },
    ] as const;

    return (
        <Dialog open={open} onOpenChange={onOpenChange}>
            <DialogContent title={t('Where should we send your money?')} description={t('Ticket revenue is paid here after each event, on your plan’s payout schedule.')}>
                <form onSubmit={submit} className="grid gap-5">
                    {account && (
                        <p className="rounded-lg bg-muted p-3 text-sm">
                            {t('Current account:')} <span className="font-semibold">{account.display_hint}</span>. {t('Saving a new one replaces it.')}
                        </p>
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
                    <Button type="submit" size="lg" disabled={form.processing}>
                        {t('Save payout account')}
                    </Button>
                </form>
            </DialogContent>
        </Dialog>
    );
}
