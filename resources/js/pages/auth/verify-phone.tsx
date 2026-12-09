import { router, useForm } from '@inertiajs/react';
import type { FormEvent } from 'react';
import { OtpInput } from '@/components/otp-input';
import { ResendButton } from '@/components/resend-button';
import { Button } from '@/components/ui/button';
import { Field } from '@/components/ui/input';
import { useTrans } from '@/hooks/use-trans';
import AuthLayout from '@/layouts/auth-layout';

export default function VerifyPhone({ phone }: { phone: string | null }) {
    const { t } = useTrans();
    const form = useForm({ code: '' });

    const submit = (event: FormEvent) => {
        event.preventDefault();
        form.post(route('phone.verify.store'), { onError: () => form.setData('code', '') });
    };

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
            </form>
        </AuthLayout>
    );
}
