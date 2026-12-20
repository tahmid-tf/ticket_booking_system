import { Link, useForm } from '@inertiajs/react';
import { ArrowLeft, KeyRound, Smartphone } from 'lucide-react';
import { useState, type FormEvent } from 'react';
import { OtpInput } from '@/components/otp-input';
import { ResendButton } from '@/components/resend-button';
import { Button } from '@/components/ui/button';
import { Field, Input } from '@/components/ui/input';
import { Tabs, TabsContent, TabsList, TabsTrigger } from '@/components/ui/overlay';
import { useTrans } from '@/hooks/use-trans';
import AuthLayout from '@/layouts/auth-layout';

function RememberMe({ checked, onChange }: { checked: boolean; onChange: (checked: boolean) => void }) {
    const { t } = useTrans();

    return (
        <label className="flex items-center gap-2 text-sm">
            <input type="checkbox" checked={checked} onChange={(event) => onChange(event.target.checked)} className="size-4 rounded accent-primary" />
            {t('Keep me signed in')}
        </label>
    );
}

/**
 * Keep the phone number and sign-in preference across both steps. If verification fails,
 * clear only the code so the user can try again.
 */
function PhoneCodeLogin() {
    const { t } = useTrans();
    const [step, setStep] = useState<'phone' | 'code'>('phone');
    const form = useForm({ phone: '', code: '', remember: true });

    const sendCode = (event?: FormEvent) => {
        event?.preventDefault();
        form.post(route('otp.send'), {
            preserveScroll: true,
            onSuccess: () => setStep('code'),
        });
    };

    const verify = (event: FormEvent) => {
        event.preventDefault();
        form.post(route('otp.login'), { onError: () => form.setData('code', '') });
    };

    if (step === 'phone') {
        return (
            <form onSubmit={sendCode} className="grid gap-5">
                <Field label={t('Mobile number')} htmlFor="phone" error={form.errors.phone} hint={t('We will text you a 6-digit code.')}>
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
            </form>
        );
    }

    return (
        <form onSubmit={verify} className="grid gap-5">
            <button type="button" onClick={() => setStep('phone')} className="flex items-center gap-1.5 text-sm text-muted-foreground hover:text-foreground">
                <ArrowLeft className="size-4" /> {t('Use a different number')}
            </button>
            <Field label={t('Code sent to :phone', { phone: form.data.phone })} htmlFor="code" error={form.errors.code}>
                <OtpInput id="code" value={form.data.code} onChange={(value) => form.setData('code', value)} aria-invalid={Boolean(form.errors.code)} autoFocus required />
            </Field>
            <RememberMe checked={form.data.remember} onChange={(checked) => form.setData('remember', checked)} />
            <Button type="submit" disabled={form.processing || form.data.code.length !== 6} className="w-full">
                {t('Sign in')}
            </Button>
            <div className="text-center">
                <ResendButton onResend={() => sendCode()} disabled={form.processing} />
            </div>
        </form>
    );
}

function PasswordLogin() {
    const { t } = useTrans();
    const form = useForm({ login: '', password: '', remember: true });

    const submit = (event: FormEvent) => {
        event.preventDefault();
        form.post(route('login.store'), { onFinish: () => form.reset('password') });
    };

    return (
        <form onSubmit={submit} className="grid gap-5">
            <Field label={t('Email or mobile number')} htmlFor="login" error={form.errors.login}>
                <Input
                    id="login"
                    autoComplete="username"
                    value={form.data.login}
                    onChange={(event) => form.setData('login', event.target.value)}
                    aria-invalid={Boolean(form.errors.login)}
                    required
                />
            </Field>
            <Field label={t('Password')} htmlFor="password" error={form.errors.password}>
                <Input
                    id="password"
                    type="password"
                    autoComplete="current-password"
                    value={form.data.password}
                    onChange={(event) => form.setData('password', event.target.value)}
                    required
                />
            </Field>
            <div className="flex items-center justify-between gap-4">
                <RememberMe checked={form.data.remember} onChange={(checked) => form.setData('remember', checked)} />
                <Link href={route('password.request')} className="text-sm font-medium text-primary hover:underline">
                    {t('Forgot password?')}
                </Link>
            </div>
            <Button type="submit" disabled={form.processing} className="w-full">
                {t('Sign in')}
            </Button>
        </form>
    );
}

/**
 * Offer two ways to sign in. An SMS code uses a phone number, while a password works with
 * either a phone number or an email address.
 */
export default function Login({ status, forOrganizer }: { status?: string | null; forOrganizer: boolean }) {
    const { t } = useTrans();

    return (
        <AuthLayout
            title={t('Welcome back')}
            description={t('Sign in to see your tickets or manage your events.')}
            footer={
                <>
                    {t('New here?')}{' '}
                    <Link href={route(forOrganizer ? 'organizer.register' : 'register')} className="font-semibold text-primary hover:underline">
                        {forOrganizer ? t('Create an organizer account') : t('Create an account')}
                    </Link>
                </>
            }
        >
            {status && <p className="mb-4 rounded-lg bg-success/10 p-3 text-sm text-success">{status}</p>}
            <Tabs defaultValue="password">
                <TabsList className="mb-6 grid h-auto w-full grid-cols-2">
                    <TabsTrigger value="code" className="h-auto min-h-8 py-1 whitespace-normal">
                        <Smartphone className="size-4 shrink-0" /> {t('Use SMS code')}
                    </TabsTrigger>
                    <TabsTrigger value="password" className="h-auto min-h-8 py-1 whitespace-normal">
                        <KeyRound className="size-4 shrink-0" /> {t('Use password')}
                    </TabsTrigger>
                </TabsList>
                <TabsContent value="code">
                    <PhoneCodeLogin />
                </TabsContent>
                <TabsContent value="password">
                    <PasswordLogin />
                </TabsContent>
            </Tabs>
        </AuthLayout>
    );
}
