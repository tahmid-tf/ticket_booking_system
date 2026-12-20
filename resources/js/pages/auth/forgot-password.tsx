import { Link, useForm } from '@inertiajs/react';
import type { FormEvent } from 'react';
import { Button } from '@/components/ui/button';
import { Field, Input } from '@/components/ui/input';
import { useTrans } from '@/hooks/use-trans';
import AuthLayout from '@/layouts/auth-layout';

/**
 * Request a password reset link for the email address on the account.
 */
export default function ForgotPassword({ status }: { status?: string | null }) {
    const { t } = useTrans();
    const form = useForm({ email: '' });

    const submit = (event: FormEvent) => {
        event.preventDefault();
        form.post(route('password.email'));
    };

    return (
        <AuthLayout
            title={t('Reset your password')}
            description={t('Enter your account email and we will send you a reset link. No email on your account? Sign in with a phone code instead.')}
            footer={
                <Link href={route('login')} className="font-semibold text-primary hover:underline">
                    {t('Back to sign in')}
                </Link>
            }
        >
            {status && <p className="mb-4 rounded-lg bg-success/10 p-3 text-sm text-success">{status}</p>}
            <form onSubmit={submit} className="grid gap-5">
                <Field label={t('Email')} htmlFor="email" error={form.errors.email}>
                    <Input id="email" type="email" autoComplete="email" value={form.data.email} onChange={(event) => form.setData('email', event.target.value)} aria-invalid={Boolean(form.errors.email)} autoFocus required />
                </Field>
                <Button type="submit" disabled={form.processing} className="w-full">
                    {t('Email reset link')}
                </Button>
            </form>
        </AuthLayout>
    );
}
