import { Link, useForm } from '@inertiajs/react';
import { useState, type FormEvent } from 'react';
import { initialVerificationData, VerificationFields, type VerificationData } from '@/components/organizer/verification-fields';
import { OptionalPasswordFields, type PasswordData } from '@/components/optional-password-fields';
import { Button } from '@/components/ui/button';
import { Field, Input } from '@/components/ui/input';
import { useTrans } from '@/hooks/use-trans';
import AuthLayout from '@/layouts/auth-layout';
import { focusFirstError } from '@/lib/focus-first-error';

/**
 * Collect the organizer's account details and verification documents in one form. Review
 * starts after phone verification.
 */
export default function RegisterOrganizer() {
    const { t } = useTrans();
    const [legalNameEdited, setLegalNameEdited] = useState(false);
    const form = useForm<VerificationData & PasswordData & { organization_name: string; name: string; phone: string; email: string }>({
        ...initialVerificationData(null),
        organization_name: '',
        name: '',
        phone: '',
        email: '',
        password: '',
        password_confirmation: '',
    });

    const submit = (event: FormEvent) => {
        event.preventDefault();
        form.post(route('organizer.register.store'), { forceFormData: true, preserveScroll: 'errors', onError: focusFirstError });
    };

    return (
        <AuthLayout
            wide
            title={t('Create Organization Account')}
            description={t('Fill this in once, confirm your number and your dashboard opens.')}
            footer={
                <>
                    {t('Already have an account?')}{' '}
                    <Link href={route('organizer.dashboard')} className="font-semibold text-primary hover:underline">
                        {t('Sign in')}
                    </Link>
                </>
            }
        >
            <form onSubmit={submit} className="grid grid-cols-1 gap-8">
                <section className="grid min-w-0 grid-cols-1 gap-5">
                    <h2 className="font-semibold">{t('About you')}</h2>
                    <div className="grid items-start gap-5 sm:grid-cols-2">
                        <Field label={t('Organizer name')} htmlFor="organization_name" error={form.errors.organization_name} hint={t('Buyers see this on your events and tickets.')}>
                            <Input
                                id="organization_name"
                                autoComplete="organization"
                                value={form.data.organization_name}
                                onChange={(event) => {
                                    const name = event.target.value;
                                    form.setData((data) => ({ ...data, organization_name: name, legal_name: legalNameEdited ? data.legal_name : name }));
                                }}
                                aria-invalid={Boolean(form.errors.organization_name)}
                                autoFocus
                                required
                            />
                        </Field>
                        <Field label={t('Your full name')} htmlFor="name" error={form.errors.name}>
                            <Input id="name" autoComplete="name" value={form.data.name} onChange={(event) => form.setData('name', event.target.value)} aria-invalid={Boolean(form.errors.name)} required />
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
                        <Field label={t('Email')} htmlFor="email" error={form.errors.email}>
                            <Input id="email" type="email" autoComplete="email" value={form.data.email} onChange={(event) => form.setData('email', event.target.value)} aria-invalid={Boolean(form.errors.email)} required />
                        </Field>
                        <OptionalPasswordFields data={form.data} errors={form.errors} onChange={(changes) => form.setData((data) => ({ ...data, ...changes }))} />
                    </div>
                </section>
                <section className="grid min-w-0 grid-cols-1 gap-5">
                    <h2 className="font-semibold">{t('Business verification')}</h2>
                    <VerificationFields
                        data={form.data}
                        errors={form.errors}
                        onChange={(changes) => {
                            if (changes.legal_name !== undefined) {
                                setLegalNameEdited(true);
                            }

                            form.setData((data) => ({ ...data, ...changes }));
                        }}
                    />
                </section>
                <Button type="submit" size="lg" disabled={form.processing} className="w-full">
                    {t('Create organizer account')}
                </Button>
            </form>
        </AuthLayout>
    );
}
