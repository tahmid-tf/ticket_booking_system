import { useForm } from '@inertiajs/react';
import type { FormEvent } from 'react';
import { toast } from 'sonner';
import { Button } from '@/components/ui/button';
import { Field, Input, NativeSelect } from '@/components/ui/input';
import { Card } from '@/components/ui/primitives';
import { useTrans } from '@/hooks/use-trans';
import SettingsLayout from '@/layouts/settings-layout';
import type { Locale } from '@/types';

interface Profile {
    name: string;
    email: string | null;
    phone: string | null;
    locale: Locale;
}

/**
 * Update personal details. The sign-in phone number has a separate verification step.
 */
export default function ProfileSettings({ profile }: { profile: Profile }) {
    const { t } = useTrans();
    const form = useForm({ name: profile.name, email: profile.email ?? '', locale: profile.locale });

    const submit = (event: FormEvent) => {
        event.preventDefault();
        form.put(route('user-profile-information.update'), {
            errorBag: 'updateProfileInformation',
            preserveScroll: true,
            onSuccess: () => toast.success(t('Profile saved.')),
        });
    };

    return (
        <SettingsLayout title={t('Profile')}>
            <Card className="p-6">
                <h2 className="text-lg font-semibold">{t('Profile')}</h2>
                <p className="mt-1 text-sm text-muted-foreground">{t('Your name appears on your tickets.')}</p>
                <form onSubmit={submit} className="mt-6 grid max-w-lg gap-5">
                    <Field label={t('Full name')} htmlFor="name" error={form.errors.name}>
                        <Input id="name" autoComplete="name" value={form.data.name} onChange={(event) => form.setData('name', event.target.value)} required />
                    </Field>
                    <Field label={t('Mobile number')} htmlFor="phone" hint={t('Contact support to change your verified number.')}>
                        <Input id="phone" value={profile.phone ?? ''} disabled readOnly />
                    </Field>
                    <Field label={t('Email (optional)')} htmlFor="email" error={form.errors.email}>
                        <Input id="email" type="email" autoComplete="email" value={form.data.email} onChange={(event) => form.setData('email', event.target.value)} />
                    </Field>
                    <Field label={t('Language')} htmlFor="locale" error={form.errors.locale}>
                        <NativeSelect id="locale" value={form.data.locale} onChange={(event) => form.setData('locale', event.target.value as Locale)}>
                            <option value="en">English</option>
                            <option value="bn">বাংলা</option>
                        </NativeSelect>
                    </Field>
                    <div>
                        <Button type="submit" disabled={form.processing}>
                            {t('Save changes')}
                        </Button>
                    </div>
                </form>
            </Card>
        </SettingsLayout>
    );
}
