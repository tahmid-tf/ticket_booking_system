import { Head, useForm } from '@inertiajs/react';
import { AlertTriangle, Building2 } from 'lucide-react';
import { useState, type FormEvent } from 'react';
import { initialVerificationData, VerificationFields, type KycDetails } from '@/components/organizer/verification-fields';
import { ViewOnlyNotice } from '@/components/organizer/view-only-notice';
import { Button } from '@/components/ui/button';
import { Field, Input } from '@/components/ui/input';
import { Badge, Card } from '@/components/ui/primitives';
import { useTrans } from '@/hooks/use-trans';
import OrganizerLayout from '@/layouts/organizer-layout';
import { focusFirstError } from '@/lib/focus-first-error';

interface Props {
    profile: { name: string; slug: string; email: string | null; phone: string | null; website: string | null; bio: string | null; logo_url: string | null };
    kyc: KycDetails;
    canManage: boolean;
}

/**
 * Suggest a public address using lowercase Latin letters, digits and hyphens. Names in
 * other scripts can produce an empty suggestion.
 */
function slugify(value: string): string {
    return value
        .toLowerCase()
        .normalize('NFKD')
        .replace(/[^a-z0-9\s-]/g, '')
        .trim()
        .replace(/[\s-]+/g, '-')
        .slice(0, 60);
}

function ProfileCard({ profile, canManage }: Pick<Props, 'profile' | 'canManage'>) {
    const { t } = useTrans();
    const [logoPreview, setLogoPreview] = useState<string | null>(profile.logo_url ?? null);
    const form = useForm<{ name: string; slug: string; email: string; phone: string; website: string; bio: string; logo: File | null }>({
        name: profile.name,
        slug: profile.slug,
        email: profile.email ?? '',
        phone: profile.phone ?? '',
        website: profile.website ?? '',
        bio: profile.bio ?? '',
        logo: null,
    });

    const submit = (event: FormEvent) => {
        event.preventDefault();
        form.post(route('organizer.details.update'), { forceFormData: true, preserveScroll: true, onError: focusFirstError });
    };

    return (
        <Card className="p-5 sm:p-6">
            <h2 className="text-lg font-semibold">{t('Public profile')}</h2>
            <p className="mt-1 text-sm text-muted-foreground">{t('This appears on your event pages and tickets.')}</p>
            <form onSubmit={submit} className="mt-6">
                <fieldset disabled={!canManage} className="grid gap-5">
                    <div className="flex items-center gap-4">
                        <div className="grid size-20 shrink-0 place-items-center overflow-hidden rounded-2xl border bg-muted">
                            {logoPreview ? <img src={logoPreview} alt="" className="size-full object-cover" /> : <Building2 className="size-8 text-muted-foreground" />}
                        </div>
                        <div className="grid gap-1.5">
                            <label htmlFor="logo" className="w-fit cursor-pointer rounded-lg border px-3 py-2 text-sm font-semibold hover:bg-muted">
                                {logoPreview ? t('Change logo') : t('Upload logo')}
                            </label>
                            <input
                                id="logo"
                                type="file"
                                accept="image/jpeg,image/png,image/webp"
                                className="sr-only"
                                onChange={(event) => {
                                    const file = event.target.files?.[0] ?? null;
                                    form.setData('logo', file);
                                    setLogoPreview(file ? URL.createObjectURL(file) : (profile.logo_url ?? null));
                                }}
                            />
                            <p className="text-xs text-muted-foreground">{t('Square image, at least 128 × 128 px, up to 2 MB.')}</p>
                            {form.errors.logo && <p className="text-sm text-destructive">{form.errors.logo}</p>}
                        </div>
                    </div>
                    <Field label={t('Organizer name')} htmlFor="name" error={form.errors.name}>
                        <Input
                            id="name"
                            value={form.data.name}
                            onChange={(event) => form.setData('name', event.target.value)}
                            aria-invalid={Boolean(form.errors.name)}
                            required
                        />
                    </Field>
                    <Field label={t('Page address')} htmlFor="slug" error={form.errors.slug} hint={t('Lowercase letters, numbers and dashes.')}>
                        <div className="flex items-center rounded-lg border border-input focus-within:border-ring focus-within:ring-3 focus-within:ring-ring/25">
                            <span className="pl-3.5 text-sm text-muted-foreground">/organizers/</span>
                            <input
                                id="slug"
                                value={form.data.slug}
                                onChange={(event) => form.setData('slug', slugify(event.target.value))}
                                className="h-11 min-w-0 flex-1 bg-transparent px-1 text-base outline-none sm:text-sm"
                                aria-invalid={Boolean(form.errors.slug)}
                                required
                            />
                        </div>
                    </Field>
                    <div className="grid gap-5 sm:grid-cols-2">
                        <Field label={t('Contact email')} htmlFor="email" error={form.errors.email}>
                            <Input id="email" type="email" value={form.data.email} onChange={(event) => form.setData('email', event.target.value)} required />
                        </Field>
                        <Field label={t('Contact phone')} htmlFor="org_phone" error={form.errors.phone}>
                            <Input id="org_phone" type="tel" inputMode="tel" value={form.data.phone} onChange={(event) => form.setData('phone', event.target.value)} required />
                        </Field>
                    </div>
                    <Field label={t('Website or Facebook page (optional)')} htmlFor="website" error={form.errors.website}>
                        <Input id="website" type="url" placeholder="https://" value={form.data.website} onChange={(event) => form.setData('website', event.target.value)} />
                    </Field>
                    <Field label={t('About (optional)')} htmlFor="bio" error={form.errors.bio}>
                        <textarea
                            id="bio"
                            rows={3}
                            maxLength={1000}
                            value={form.data.bio}
                            onChange={(event) => form.setData('bio', event.target.value)}
                            className="w-full rounded-lg border border-input bg-background px-3.5 py-2.5 text-base outline-none focus-visible:border-ring focus-visible:ring-3 focus-visible:ring-ring/25 sm:text-sm"
                        />
                    </Field>
                </fieldset>
                {canManage && (
                    <Button type="submit" disabled={form.processing} className="mt-6">
                        {t('Save changes')}
                    </Button>
                )}
            </form>
        </Card>
    );
}

function VerificationCard({ kyc, canManage }: Pick<Props, 'kyc' | 'canManage'>) {
    const { t } = useTrans();
    const form = useForm(initialVerificationData(kyc));
    const status = {
        pending: <Badge variant="secondary">{t('In review')}</Badge>,
        verified: <Badge variant="success">{t('Verified')}</Badge>,
        rejected: <Badge variant="destructive">{t('Needs changes')}</Badge>,
    }[kyc.status];

    const submit = (event: FormEvent) => {
        event.preventDefault();
        form.post(route('organizer.details.verification'), { forceFormData: true, preserveScroll: true, onError: focusFirstError });
    };

    return (
        <Card className="scroll-mt-20 p-5 sm:p-6" id="verification">
            <div className="flex flex-wrap items-center gap-3">
                <h2 className="text-lg font-semibold">{t('Business verification')}</h2>
                {status}
            </div>
            {kyc.notes && (
                <div className="mt-4 flex gap-3 rounded-xl border border-destructive/30 bg-destructive/10 p-4 text-sm">
                    <AlertTriangle className="size-5 shrink-0 text-destructive" aria-hidden />
                    <div>
                        <p className="font-semibold">{t('Please fix and resubmit')}</p>
                        <p className="mt-1">{kyc.notes}</p>
                    </div>
                </div>
            )}
            <form onSubmit={submit} className="mt-6 grid grid-cols-1 gap-5">
                <fieldset disabled={!canManage} className="grid min-w-0 grid-cols-1 gap-5">
                    <VerificationFields data={form.data} errors={form.errors} documents={kyc.documents} onChange={(changes) => form.setData((data) => ({ ...data, ...changes }))} />
                </fieldset>
                {canManage && (
                    <div>
                        <Button type="submit" disabled={form.processing}>
                            {kyc.status === 'rejected' ? t('Submit for review') : t('Save changes')}
                        </Button>
                    </div>
                )}
            </form>
        </Card>
    );
}

/**
 * Edit the organizer's public profile and update the documents used for verification.
 */
export default function OrganizerDetails({ profile, kyc, canManage }: Props) {
    const { t } = useTrans();

    return (
        <OrganizerLayout title={t('Organizer details')}>
            <Head title={t('Organizer details')} />
            <div className="grid max-w-3xl grid-cols-1 gap-6 xl:max-w-none xl:grid-cols-2">
                {!canManage && <ViewOnlyNotice className="xl:col-span-2" />}
                <ProfileCard profile={profile} canManage={canManage} />
                <VerificationCard kyc={kyc} canManage={canManage} />
            </div>
        </OrganizerLayout>
    );
}
