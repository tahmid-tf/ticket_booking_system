import { useForm } from '@inertiajs/react';
import { useState, type FormEvent } from 'react';
import { OtpInput } from '@/components/otp-input';
import { Button } from '@/components/ui/button';
import { Field, Input } from '@/components/ui/input';
import { useTrans } from '@/hooks/use-trans';
import AuthLayout from '@/layouts/auth-layout';

/**
 * Complete sign-in with an authenticator code or a recovery code.
 */
export default function TwoFactorChallenge() {
    const { t } = useTrans();
    const [useRecovery, setUseRecovery] = useState(false);
    const form = useForm({ code: '', recovery_code: '' });

    /**
     * Send only the credential for the selected challenge. Switching to a recovery code can
     * leave a previous authenticator code in the form.
     */
    const submit = (event: FormEvent) => {
        event.preventDefault();
        form.transform((data) => (useRecovery ? { recovery_code: data.recovery_code } : { code: data.code }));
        form.post(route('two-factor.login.store'), { onError: () => form.reset() });
    };

    return (
        <AuthLayout
            title={t('Two-factor authentication')}
            description={useRecovery ? t('Enter one of your emergency recovery codes.') : t('Enter the 6-digit code from your authenticator app.')}
        >
            <form onSubmit={submit} className="grid gap-5">
                {useRecovery ? (
                    <Field label={t('Recovery code')} htmlFor="recovery_code" error={form.errors.recovery_code}>
                        <Input id="recovery_code" autoComplete="off" value={form.data.recovery_code} onChange={(event) => form.setData('recovery_code', event.target.value)} autoFocus required />
                    </Field>
                ) : (
                    <Field label={t('Authentication code')} htmlFor="code" error={form.errors.code}>
                        <OtpInput id="code" value={form.data.code} onChange={(value) => form.setData('code', value)} aria-invalid={Boolean(form.errors.code)} autoFocus required />
                    </Field>
                )}
                <Button type="submit" disabled={form.processing} className="w-full">
                    {t('Continue')}
                </Button>
                <button
                    type="button"
                    onClick={() => {
                        setUseRecovery(!useRecovery);
                        form.clearErrors();
                    }}
                    className="text-sm font-medium text-primary hover:underline"
                >
                    {useRecovery ? t('Use an authenticator code') : t('Use a recovery code')}
                </button>
            </form>
        </AuthLayout>
    );
}
