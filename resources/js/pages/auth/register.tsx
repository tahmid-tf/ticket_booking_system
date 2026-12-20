import { Link, useForm } from '@inertiajs/react';
import type { FormEvent } from 'react';
import { OptionalPasswordFields } from '@/components/optional-password-fields';
import { Button } from '@/components/ui/button';
import { Field, Input } from '@/components/ui/input';
import { useTrans } from '@/hooks/use-trans';
import AuthLayout from '@/layouts/auth-layout';

/**
 * Create a buyer account with a mobile number. Buyers can skip the password and sign in by
 * SMS.
 */
export default function Register() {
    const { t } = useTrans();
    const form = useForm({ name: '', phone: '', email: '', password: '', password_confirmation: '' });

    const submit = (event: FormEvent) => {
        event.preventDefault();
        form.post(route('register.store'));
    };

    return (
        <AuthLayout
            title={t('Create your account')}
            description={t('Buy tickets in seconds and find them all in one place.')}
            footer={
                <>
                    {t('Already have an account?')}{' '}
                    <Link href={route('login')} className="font-semibold text-primary hover:underline">
                        {t('Sign in')}
                    </Link>
                    <span className="mt-2 block">
                        {t('Selling tickets?')}{' '}
                        <Link href={route('organizer.register')} className="font-semibold text-primary hover:underline">
                            {t('Create an organizer account')}
                        </Link>
                    </span>
                </>
            }
        >
            <form onSubmit={submit} className="grid gap-5">
                <Field label={t('Full name')} htmlFor="name" error={form.errors.name}>
                    <Input id="name" autoComplete="name" value={form.data.name} onChange={(event) => form.setData('name', event.target.value)} aria-invalid={Boolean(form.errors.name)} autoFocus required />
                </Field>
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
                        required
                    />
                </Field>
                <Field label={t('Email (optional)')} htmlFor="email" error={form.errors.email} hint={t('For ticket receipts.')}>
                    <Input id="email" type="email" autoComplete="email" value={form.data.email} onChange={(event) => form.setData('email', event.target.value)} aria-invalid={Boolean(form.errors.email)} />
                </Field>
                <OptionalPasswordFields data={form.data} errors={form.errors} onChange={(changes) => form.setData((data) => ({ ...data, ...changes }))} />
                <Button type="submit" disabled={form.processing} className="w-full">
                    {t('Create account')}
                </Button>
            </form>
        </AuthLayout>
    );
}
