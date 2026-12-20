import { Head, Link, router, useForm } from '@inertiajs/react';
import { ShieldCheck } from 'lucide-react';
import { useState, type FormEvent } from 'react';
import { Toaster } from 'sonner';
import { FlashToasts } from '@/components/flash-toasts';
import { LocaleSwitcher } from '@/components/locale-switcher';
import { initialVerificationData, VerificationFields, type KycDetails, type VerificationData } from '@/components/organizer/verification-fields';
import { ThemeToggle } from '@/components/theme-toggle';
import { Button, buttonVariants } from '@/components/ui/button';
import { Field, Input } from '@/components/ui/input';
import { Card } from '@/components/ui/primitives';
import { useTrans } from '@/hooks/use-trans';
import { Logo } from '@/layouts/public-layout';
import { focusFirstError } from '@/lib/focus-first-error';

interface Props {
    staffNotice: boolean;
    organization: { name: string | null; email: string | null; phone: string | null };
    kyc: KycDetails | null;
}

function SetupForm({ organization, kyc }: Omit<Props, 'staffNotice'>) {
    const { t } = useTrans();
    const [legalNameEdited, setLegalNameEdited] = useState(Boolean(kyc?.legal_name));
    const form = useForm<VerificationData & { name: string; email: string; phone: string }>({
        ...initialVerificationData(kyc),
        name: organization.name ?? '',
        email: organization.email ?? '',
        phone: organization.phone ?? '',
    });

    const submit = (event: FormEvent) => {
        event.preventDefault();
        form.post(route('organizer.onboarding.store'), { forceFormData: true, preserveScroll: 'errors', onError: focusFirstError });
    };

    return (
        <form onSubmit={submit} className="grid grid-cols-1 gap-8">
            <section className="grid min-w-0 grid-cols-1 gap-5">
                <h2 className="font-semibold">{t('Your organization')}</h2>
                <Field label={t('Organizer name')} htmlFor="name" error={form.errors.name} hint={t('Buyers see this on your events and tickets.')}>
                    <Input
                        id="name"
                        value={form.data.name}
                        onChange={(event) => {
                            const name = event.target.value;
                            form.setData((data) => ({ ...data, name, legal_name: legalNameEdited ? data.legal_name : name }));
                        }}
                        aria-invalid={Boolean(form.errors.name)}
                        autoFocus
                        required
                    />
                </Field>
                <div className="grid items-start gap-5 sm:grid-cols-2">
                    <Field label={t('Contact email')} htmlFor="email" error={form.errors.email}>
                        <Input id="email" type="email" value={form.data.email} onChange={(event) => form.setData('email', event.target.value)} aria-invalid={Boolean(form.errors.email)} required />
                    </Field>
                    <Field label={t('Contact phone')} htmlFor="org_phone" error={form.errors.phone}>
                        <Input id="org_phone" type="tel" inputMode="tel" value={form.data.phone} onChange={(event) => form.setData('phone', event.target.value)} aria-invalid={Boolean(form.errors.phone)} required />
                    </Field>
                </div>
            </section>
            <section className="grid min-w-0 grid-cols-1 gap-5">
                <h2 className="font-semibold">{t('Business verification')}</h2>
                <VerificationFields
                    data={form.data}
                    errors={form.errors}
                    documents={kyc?.documents}
                    onChange={(changes) => {
                        if (changes.legal_name !== undefined) {
                            setLegalNameEdited(true);
                        }

                        form.setData((data) => ({ ...data, ...changes }));
                    }}
                />
            </section>
            <Button type="submit" size="lg" disabled={form.processing}>
                {t('Create organizer account')}
            </Button>
        </form>
    );
}

/**
 * Set up an organization for someone who already has an account. New organizers provide the
 * same details during registration.
 */
export default function Onboarding({ staffNotice, organization, kyc }: Props) {
    const { t } = useTrans();

    return (
        <div className="min-h-dvh bg-muted/30">
            <Head title={t('Set up your organizer account')} />
            <header className="flex h-16 items-center justify-between border-b bg-background px-4 sm:px-6">
                <Logo />
                <div className="flex items-center gap-1">
                    <LocaleSwitcher />
                    <ThemeToggle />
                    <button type="button" onClick={() => router.post(route('logout'))} className="h-9 rounded-lg px-3 text-sm font-medium text-muted-foreground hover:bg-muted hover:text-foreground">
                        {t('Sign out')}
                    </button>
                </div>
            </header>
            {staffNotice ? (
                <main className="mx-auto max-w-lg px-4 py-12 sm:py-20">
                    <Card className="p-6 sm:p-8">
                        <span className="flex size-11 items-center justify-center rounded-full bg-primary/10 text-primary">
                            <ShieldCheck className="size-5" aria-hidden />
                        </span>
                        <h1 className="mt-4 text-xl font-bold tracking-tight">{t('You are signed in as platform staff')}</h1>
                        <p className="mt-2 text-sm text-muted-foreground">
                            {t('Staff accounts run the admin panel. To sell tickets, sign out and use an organizer account, or create a new one.')}
                        </p>
                        <div className="mt-6 grid gap-2 sm:grid-cols-2">
                            <a href="/admin" className={buttonVariants()}>
                                {t('Go to the admin panel')}
                            </a>
                            <Button variant="outline" onClick={() => router.post(route('logout'))}>
                                {t('Sign out')}
                            </Button>
                        </div>
                        <Link href={route('organizer.onboarding', { as_organizer: 1 })} className="mt-5 block text-center text-xs text-muted-foreground underline-offset-4 hover:text-foreground hover:underline">
                            {t('Set up an organization with this account anyway')}
                        </Link>
                    </Card>
                </main>
            ) : (
                <main className="mx-auto max-w-2xl px-4 py-8 sm:py-12">
                    <h1 className="text-2xl font-bold tracking-tight sm:text-3xl">{t('Set up your organizer account')}</h1>
                    <p className="mt-2 text-sm text-muted-foreground">{t('Fill this in once. You can create events while we check your documents, usually within one working day.')}</p>
                    <Card className="mt-6 p-5 sm:p-8">
                        <SetupForm organization={organization} kyc={kyc} />
                    </Card>
                </main>
            )}
            <FlashToasts />
            <Toaster position="top-center" richColors />
        </div>
    );
}
