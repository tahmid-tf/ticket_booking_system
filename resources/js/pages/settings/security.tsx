import { router, useForm } from '@inertiajs/react';
import { Copy, ShieldCheck, ShieldOff } from 'lucide-react';
import type { FormEvent } from 'react';
import { toast } from 'sonner';
import { OtpInput } from '@/components/otp-input';
import { Button } from '@/components/ui/button';
import { Field, Input } from '@/components/ui/input';
import { Badge, Card } from '@/components/ui/primitives';
import { useTrans } from '@/hooks/use-trans';
import SettingsLayout from '@/layouts/settings-layout';

interface TwoFactor {
    enabled: boolean;
    confirmed: boolean;
    qrSvg: string | null;
    setupKey: string | null;
    recoveryCodes: string[];
}

function PasswordCard() {
    const { t } = useTrans();
    const form = useForm({ current_password: '', password: '', password_confirmation: '' });

    const submit = (event: FormEvent) => {
        event.preventDefault();
        form.put(route('user-password.update'), {
            errorBag: 'updatePassword',
            preserveScroll: true,
            onSuccess: () => {
                form.reset();
                toast.success(t('Password updated.'));
            },
            onError: () => form.reset('password', 'password_confirmation'),
        });
    };

    return (
        <Card className="p-6">
            <h2 className="text-lg font-semibold">{t('Password')}</h2>
            <form onSubmit={submit} className="mt-6 grid max-w-lg gap-5">
                <Field label={t('Current password')} htmlFor="current_password" error={form.errors.current_password}>
                    <Input id="current_password" type="password" autoComplete="current-password" value={form.data.current_password} onChange={(event) => form.setData('current_password', event.target.value)} required />
                </Field>
                <Field label={t('New password')} htmlFor="new_password" error={form.errors.password}>
                    <Input id="new_password" type="password" autoComplete="new-password" value={form.data.password} onChange={(event) => form.setData('password', event.target.value)} required />
                </Field>
                <Field label={t('Confirm password')} htmlFor="new_password_confirmation" error={form.errors.password_confirmation}>
                    <Input id="new_password_confirmation" type="password" autoComplete="new-password" value={form.data.password_confirmation} onChange={(event) => form.setData('password_confirmation', event.target.value)} required />
                </Field>
                <div>
                    <Button type="submit" disabled={form.processing}>
                        {t('Update password')}
                    </Button>
                </div>
            </form>
        </Card>
    );
}

function SetPasswordCard() {
    const { t } = useTrans();
    const form = useForm({ password: '', password_confirmation: '' });

    const submit = (event: FormEvent) => {
        event.preventDefault();
        form.post(route('settings.password.store'), { preserveScroll: true, onError: () => form.reset() });
    };

    return (
        <Card className="p-6">
            <h2 className="text-lg font-semibold">{t('Set a password')}</h2>
            <p className="mt-1 max-w-prose text-sm text-muted-foreground">{t('You sign in with an SMS code. Add a password to sign in without one and to turn on two-factor authentication.')}</p>
            <form onSubmit={submit} className="mt-6 grid max-w-lg gap-5">
                <Field label={t('New password')} htmlFor="first_password" error={form.errors.password} hint={t('At least 8 characters.')}>
                    <Input id="first_password" type="password" autoComplete="new-password" value={form.data.password} onChange={(event) => form.setData('password', event.target.value)} required />
                </Field>
                <Field label={t('Confirm password')} htmlFor="first_password_confirmation" error={form.errors.password_confirmation}>
                    <Input id="first_password_confirmation" type="password" autoComplete="new-password" value={form.data.password_confirmation} onChange={(event) => form.setData('password_confirmation', event.target.value)} required />
                </Field>
                <div>
                    <Button type="submit" disabled={form.processing}>
                        {t('Save password')}
                    </Button>
                </div>
            </form>
        </Card>
    );
}

/**
 * Pair the authenticator first, then confirm it with a code. Refresh the security settings
 * and shared account state together after each change.
 */
function TwoFactorCard({ twoFactor }: { twoFactor: TwoFactor }) {
    const { t } = useTrans();
    const confirmForm = useForm({ code: '' });

    const reload = () => router.reload({ only: ['twoFactor', 'auth'] });

    const enable = () => router.post(route('two-factor.enable'), {}, { preserveScroll: true, onSuccess: reload });
    const disable = () => router.delete(route('two-factor.disable'), { preserveScroll: true, onSuccess: reload });
    const regenerate = () => router.post(route('two-factor.regenerate-recovery-codes'), {}, { preserveScroll: true, onSuccess: reload });

    const confirm = (event: FormEvent) => {
        event.preventDefault();
        confirmForm.post(route('two-factor.confirm'), {
            errorBag: 'confirmTwoFactorAuthentication',
            preserveScroll: true,
            onSuccess: () => {
                confirmForm.reset();
                toast.success(t('Two-factor authentication is on.'));
                reload();
            },
        });
    };

    const copyCodes = () => {
        void navigator.clipboard.writeText(twoFactor.recoveryCodes.join('\n'));
        toast.success(t('Recovery codes copied'));
    };

    return (
        <Card className="p-6">
            <div className="flex flex-wrap items-center gap-3">
                <h2 className="text-lg font-semibold">{t('Two-factor authentication')}</h2>
                {twoFactor.confirmed ? <Badge variant="success">{t('On')}</Badge> : <Badge variant="secondary">{t('Off')}</Badge>}
            </div>
            <p className="mt-1 max-w-prose text-sm text-muted-foreground">
                {t('Protect your account with a code from an authenticator app (Google Authenticator, Microsoft Authenticator, 1Password) each time you sign in.')}
            </p>

            {!twoFactor.enabled && (
                <Button onClick={enable} className="mt-6">
                    <ShieldCheck /> {t('Turn on')}
                </Button>
            )}

            {twoFactor.enabled && !twoFactor.confirmed && (
                <div className="mt-6 grid gap-6 sm:grid-cols-[auto_1fr] sm:items-start">
                    {twoFactor.qrSvg && <div className="w-fit rounded-xl bg-white p-3" dangerouslySetInnerHTML={{ __html: twoFactor.qrSvg }} aria-label={t('QR code for your authenticator app')} role="img" />}
                    <div className="grid gap-4">
                        <p className="text-sm">{t('Scan the QR code with your authenticator app, or enter this key:')}</p>
                        <code className="w-fit rounded-lg bg-muted px-3 py-2 font-mono text-sm break-all">{twoFactor.setupKey}</code>
                        <form onSubmit={confirm} className="grid max-w-xs gap-4">
                            <Field label={t('Code from the app')} htmlFor="tfa_code" error={confirmForm.errors.code}>
                                <OtpInput id="tfa_code" value={confirmForm.data.code} onChange={(value) => confirmForm.setData('code', value)} required />
                            </Field>
                            <div className="flex gap-2">
                                <Button type="submit" disabled={confirmForm.processing || confirmForm.data.code.length !== 6}>
                                    {t('Confirm')}
                                </Button>
                                <Button type="button" variant="ghost" onClick={disable}>
                                    {t('Cancel')}
                                </Button>
                            </div>
                        </form>
                    </div>
                </div>
            )}

            {twoFactor.confirmed && (
                <div className="mt-6 grid gap-4">
                    <div>
                        <h3 className="font-semibold">{t('Recovery codes')}</h3>
                        <p className="mt-1 text-sm text-muted-foreground">{t('Store these somewhere safe. Each code signs you in once if you lose your phone.')}</p>
                    </div>
                    <ul className="grid w-fit grid-cols-2 gap-x-6 gap-y-1 rounded-xl bg-muted p-4 font-mono text-sm">
                        {twoFactor.recoveryCodes.map((code) => (
                            <li key={code}>{code}</li>
                        ))}
                    </ul>
                    <div className="flex flex-wrap gap-2">
                        <Button variant="outline" size="sm" onClick={copyCodes}>
                            <Copy /> {t('Copy codes')}
                        </Button>
                        <Button variant="outline" size="sm" onClick={regenerate}>
                            {t('Generate new codes')}
                        </Button>
                        <Button variant="ghost" size="sm" onClick={disable} className="text-destructive">
                            <ShieldOff /> {t('Turn off')}
                        </Button>
                    </div>
                </div>
            )}
        </Card>
    );
}

/**
 * Manage passwords and two-factor authentication. Accounts created by SMS need a password
 * before setting up an authenticator.
 */
export default function SecuritySettings({ twoFactor, hasPassword }: { twoFactor: TwoFactor | null; hasPassword: boolean }) {
    const { t } = useTrans();

    return (
        <SettingsLayout title={t('Security')}>
            {hasPassword ? <PasswordCard /> : <SetPasswordCard />}
            {twoFactor && <TwoFactorCard twoFactor={twoFactor} />}
        </SettingsLayout>
    );
}
