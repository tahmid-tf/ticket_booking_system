import { useForm } from '@inertiajs/react';
import type { FormEvent } from 'react';
import { Button } from '@/components/ui/button';
import { Field, Input } from '@/components/ui/input';
import { useTrans } from '@/hooks/use-trans';
import AuthLayout from '@/layouts/auth-layout';

/**
 * Confirm the signed-in user's password before continuing to a sensitive page.
 */
export default function ConfirmPassword() {
    const { t } = useTrans();
    const form = useForm({ password: '' });

    const submit = (event: FormEvent) => {
        event.preventDefault();
        form.post(route('password.confirm.store'), { onFinish: () => form.reset() });
    };

    return (
        <AuthLayout title={t('Confirm your password')} description={t('This is a secure area. Please confirm your password to continue.')}>
            <form onSubmit={submit} className="grid gap-5">
                <Field label={t('Password')} htmlFor="password" error={form.errors.password}>
                    <Input id="password" type="password" autoComplete="current-password" value={form.data.password} onChange={(event) => form.setData('password', event.target.value)} autoFocus required />
                </Field>
                <Button type="submit" disabled={form.processing} className="w-full">
                    {t('Confirm')}
                </Button>
            </form>
        </AuthLayout>
    );
}
