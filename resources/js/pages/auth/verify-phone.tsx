import { router, useForm } from '@inertiajs/react';
import { useState, type FormEvent } from 'react';
import { OtpInput } from '@/components/otp-input';
import { ResendButton } from '@/components/resend-button';
import { Button } from '@/components/ui/button';
import { Field, Input } from '@/components/ui/input';
import { useTrans } from '@/hooks/use-trans';
import AuthLayout from '@/layouts/auth-layout';

/**
 * Let users correct an unverified number. Return to code entry only after the server
 * accepts the replacement.
 */
function ChangeNumberForm({ onDone }: { onDone: () => void }) {
    const { t } = useTrans();
    const form = useForm({ phone: '' });

    const submit = (event: FormEvent) => {
        event.preventDefault();
        form.put(route('phone.verify.number'), { preserveScroll: true, onSuccess: onDone });
    };

    return (
        <form onSubmit={submit} className="grid gap-5">
            <Field label={t('Mobile number')} htmlFor="phone" error={form.errors.phone} hint={t('We will text you a code to verify it.')}>
                <Input
                    id="phone"
                    type="tel"
                    inputMode="tel"
                    autoComplete="tel"
                    placeholder="01712 345678"
                    value={form.data.phone}
                    onChange={(event) => form.setData('phone', event.target.value)}
                    aria-invalid={Boolean(form.errors.phone)}
                    autoFocus
                    required
                />
            </Field>
            <Button type="submit" disabled={form.processing} className="w-full">
                {t('Send code')}
            </Button>
            <button type="button" onClick={onDone} className="text-sm text-muted-foreground hover:text-foreground">
                {t('Cancel')}
            </button>
        </form>
    );
}

/**
 * Verify the phone number by SMS. The user can correct a typing mistake before confirming
 * it.
 */
export default function VerifyPhone({ phone }: { phone: string | null }) {
    const { t } = useTrans();
    const [changingNumber, setChangingNumber] = useState(false);
    const form = useForm({ code: '' });

    const submit = (event: FormEvent) => {
        event.preventDefault();
        form.post(route('phone.verify.store'), { onError: () => form.setData('code', '') });
    };

    if (changingNumber) {
        return (
            <AuthLayout title={t('Change your number')} description={t('Enter the number you want to use for this account.')}>
                <ChangeNumberForm onDone={() => setChangingNumber(false)} />
            </AuthLayout>
        );
    }

    return (
        <AuthLayout title={t('Verify your number')} description={t('Enter the 6-digit code we sent to :phone.', { phone: phone ?? '' })}>
            <form onSubmit={submit} className="grid gap-5">
                <Field label={t('Verification code')} htmlFor="code" error={form.errors.code}>
                    <OtpInput id="code" value={form.data.code} onChange={(value) => form.setData('code', value)} aria-invalid={Boolean(form.errors.code)} autoFocus required />
                </Field>
                <Button type="submit" disabled={form.processing || form.data.code.length !== 6} className="w-full">
                    {t('Verify')}
                </Button>
                <div className="flex items-center justify-between gap-4">
                    <ResendButton onResend={() => router.post(route('phone.verify.send'), {}, { preserveScroll: true })} />
                    <button type="button" onClick={() => router.post(route('logout'))} className="text-sm text-muted-foreground hover:text-foreground">
                        {t('Sign out')}
                    </button>
                </div>
                <p className="border-t pt-4 text-center text-sm text-muted-foreground">
                    {t('Wrong number?')}{' '}
                    <button type="button" onClick={() => setChangingNumber(true)} className="font-semibold text-primary hover:underline">
                        {t('Change it')}
                    </button>
                </p>
            </form>
        </AuthLayout>
    );
}
