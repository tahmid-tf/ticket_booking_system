import { useForm } from '@inertiajs/react';
import type { FormEvent } from 'react';
import { Button } from '@/components/ui/button';
import { Field, Input } from '@/components/ui/input';
import { useTrans } from '@/hooks/use-trans';
import AuthLayout from '@/layouts/auth-layout';

/**
 * Submit the new password with the token from the reset link.
 */
export default function ResetPassword({ token, email }: { token: string; email: string | null }) {
    const { t } = useTrans();
    const form = useForm({ token, email: email ?? '', password: '', password_confirmation: '' });

    const submit = (event: FormEvent) => {
        event.preventDefault();
        form.post(route('password.update'), { onFinish: () => form.reset('password', 'password_confirmation') });
    };

    return (
        <AuthLayout title={t('Choose a new password')}>
            <form onSubmit={submit} className="grid gap-5">
                <Field label={t('Email')} htmlFor="email" error={form.errors.email}>
                    <Input id="email" type="email" autoComplete="email" value={form.data.email} onChange={(event) => form.setData('email', event.target.value)} required />
                </Field>
                <Field label={t('New password')} htmlFor="password" error={form.errors.password}>
                    <Input id="password" type="password" autoComplete="new-password" value={form.data.password} onChange={(event) => form.setData('password', event.target.value)} aria-invalid={Boolean(form.errors.password)} autoFocus required />
                </Field>
                <Field label={t('Confirm password')} htmlFor="password_confirmation" error={form.errors.password_confirmation}>
                    <Input id="password_confirmation" type="password" autoComplete="new-password" value={form.data.password_confirmation} onChange={(event) => form.setData('password_confirmation', event.target.value)} required />
                </Field>
                <Button type="submit" disabled={form.processing} className="w-full">
                    {t('Reset password')}
                </Button>
            </form>
        </AuthLayout>
    );
}
