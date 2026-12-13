import { Head, Link, router, useForm } from '@inertiajs/react';
import { AlertTriangle, ArrowLeft, Building2, FileCheck2, ShieldCheck, Upload } from 'lucide-react';
import { useState, type FormEvent, type ReactNode } from 'react';
import { Toaster } from 'sonner';
import { FlashToasts } from '@/components/flash-toasts';
import { LocaleSwitcher } from '@/components/locale-switcher';
import { ThemeToggle } from '@/components/theme-toggle';
import { Button, buttonVariants } from '@/components/ui/button';
import { Stepper } from '@/components/ui/controls';
import { Field, Input } from '@/components/ui/input';
import { Card } from '@/components/ui/primitives';
import { useTrans } from '@/hooks/use-trans';
import { Logo } from '@/layouts/public-layout';
import { cn } from '@/lib/utils';

type Step = 'organization' | 'verification';
type DocumentKey = 'trade_licence' | 'owner_nid' | 'tin_certificate';

interface OrganizationData {
    name: string;
    slug: string;
    email: string | null;
    phone: string | null;
    website: string | null;
    bio: string | null;
    logo_url: string | null;
    legal_name: string | null;
    trade_licence: string | null;
    tin: string | null;
    bin: string | null;
    kyc_status: 'pending' | 'verified' | 'rejected';
    kyc_notes: string | null;
    documents: Record<DocumentKey, string | null>;
}

interface Props {
    staffNotice: boolean;
    step: Step;
    progress: Record<Step, boolean>;
    organization: OrganizationData | null;
    defaults: { email: string | null; phone: string | null };
}

const STEPS: Step[] = ['organization', 'verification'];

function slugify(value: string): string {
    return value
        .toLowerCase()
        .normalize('NFKD')
        .replace(/[^a-z0-9\s-]/g, '')
        .trim()
        .replace(/[\s-]+/g, '-')
        .slice(0, 60);
}

function StepHeader({ title, description }: { title: string; description: string }) {
    return (
        <div className="mb-6">
            <h2 className="text-xl font-bold tracking-tight">{title}</h2>
            <p className="mt-1 text-sm text-muted-foreground">{description}</p>
        </div>
    );
}

function StepActions({ step, processing, submitLabel }: { step: Step; processing: boolean; submitLabel: string }) {
    const { t } = useTrans();
    const previous = STEPS[STEPS.indexOf(step) - 1];

    return (
        <div className="mt-8 flex items-center justify-between gap-4 border-t pt-6">
            {previous ? (
                <Link href={route('organizer.onboarding', { step: previous })} className="flex items-center gap-1.5 text-sm font-medium text-muted-foreground hover:text-foreground">
                    <ArrowLeft className="size-4" /> {t('Back')}
                </Link>
            ) : (
                <span />
            )}
            <Button type="submit" disabled={processing}>
                {submitLabel}
            </Button>
        </div>
    );
}

function FileField({ id, label, hint, current, error, onChange }: { id: string; label: string; hint?: string; current: string | null; error?: string; onChange: (file: File | null) => void }) {
    const { t } = useTrans();
    const [chosen, setChosen] = useState<string | null>(null);

    return (
        <Field label={label} htmlFor={id} error={error} hint={hint}>
            <label
                htmlFor={id}
                className={cn(
                    'flex cursor-pointer items-center gap-3 rounded-lg border border-dashed px-4 py-3 text-sm transition-colors hover:bg-muted/50 focus-within:ring-3 focus-within:ring-ring/25',
                    error && 'border-destructive',
                )}
            >
                {chosen || current ? <FileCheck2 className="size-5 shrink-0 text-success" /> : <Upload className="size-5 shrink-0 text-muted-foreground" />}
                <span className="min-w-0 flex-1 truncate">{chosen ?? current ?? t('Choose a file (JPG, PNG or PDF, up to 5 MB)')}</span>
                {(chosen || current) && <span className="shrink-0 font-medium text-primary">{t('Replace')}</span>}
                <input
                    id={id}
                    type="file"
                    accept="image/jpeg,image/png,image/webp,application/pdf"
                    className="sr-only"
                    onChange={(event) => {
                        const file = event.target.files?.[0] ?? null;
                        setChosen(file?.name ?? null);
                        onChange(file);
                    }}
                />
            </label>
        </Field>
    );
}

function OrganizationStep({ organization, defaults }: Pick<Props, 'organization' | 'defaults'>) {
    const { t } = useTrans();
    const [slugEdited, setSlugEdited] = useState(Boolean(organization));
    const [logoPreview, setLogoPreview] = useState<string | null>(organization?.logo_url ?? null);
    const form = useForm<{ name: string; slug: string; email: string; phone: string; website: string; bio: string; logo: File | null }>({
        name: organization?.name ?? '',
        slug: organization?.slug ?? '',
        email: organization?.email ?? defaults.email ?? '',
        phone: organization?.phone ?? defaults.phone ?? '',
        website: organization?.website ?? '',
        bio: organization?.bio ?? '',
        logo: null,
    });

    const submit = (event: FormEvent) => {
        event.preventDefault();
        form.post(route('organizer.onboarding.organization'), { forceFormData: true, preserveScroll: 'errors' });
    };

    return (
        <form onSubmit={submit}>
            <StepHeader title={t('Tell buyers who you are')} description={t('This appears on your event pages and tickets.')} />
            <div className="grid gap-5">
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
                                setLogoPreview(file ? URL.createObjectURL(file) : (organization?.logo_url ?? null));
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
                        onChange={(event) => {
                            form.setData((data) => ({ ...data, name: event.target.value, slug: slugEdited ? data.slug : slugify(event.target.value) }));
                        }}
                        aria-invalid={Boolean(form.errors.name)}
                        autoFocus={!organization}
                        required
                    />
                </Field>
                <Field label={t('Page address')} htmlFor="slug" error={form.errors.slug} hint={t('Lowercase letters, numbers and dashes.')}>
                    <div className="flex items-center rounded-lg border border-input focus-within:border-ring focus-within:ring-3 focus-within:ring-ring/25">
                        <span className="pl-3.5 text-sm text-muted-foreground">/o/</span>
                        <input
                            id="slug"
                            value={form.data.slug}
                            onChange={(event) => {
                                setSlugEdited(true);
                                form.setData('slug', slugify(event.target.value));
                            }}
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
            </div>
            <StepActions step="organization" processing={form.processing} submitLabel={t('Save and continue')} />
        </form>
    );
}

function VerificationStep({ organization }: { organization: OrganizationData }) {
    const { t } = useTrans();
    const form = useForm<{
        legal_name: string;
        trade_licence: string;
        tin: string;
        bin: string;
        trade_licence_file: File | null;
        owner_nid_file: File | null;
        tin_certificate_file: File | null;
    }>({
        legal_name: organization.legal_name ?? organization.name,
        trade_licence: organization.trade_licence ?? '',
        tin: organization.tin ?? '',
        bin: organization.bin ?? '',
        trade_licence_file: null,
        owner_nid_file: null,
        tin_certificate_file: null,
    });

    const submit = (event: FormEvent) => {
        event.preventDefault();
        form.post(route('organizer.onboarding.verification'), { forceFormData: true, preserveScroll: 'errors' });
    };

    return (
        <form onSubmit={submit}>
            <StepHeader title={t('Verify your business')} description={t('We check these documents before your first payout. You can create events while we review, usually within one working day.')} />
            {organization.kyc_status === 'rejected' && organization.kyc_notes && (
                <div className="mb-6 flex gap-3 rounded-xl border border-destructive/30 bg-destructive/10 p-4 text-sm">
                    <AlertTriangle className="size-5 shrink-0 text-destructive" />
                    <div>
                        <p className="font-semibold">{t('Please fix and resubmit')}</p>
                        <p className="mt-1">{organization.kyc_notes}</p>
                    </div>
                </div>
            )}
            <div className="grid gap-5">
                <Field label={t('Legal business name')} htmlFor="legal_name" error={form.errors.legal_name} hint={t('As written on your trade licence.')}>
                    <Input id="legal_name" value={form.data.legal_name} onChange={(event) => form.setData('legal_name', event.target.value)} required />
                </Field>
                <div className="grid gap-5 sm:grid-cols-3">
                    <Field label={t('Trade licence no.')} htmlFor="trade_licence" error={form.errors.trade_licence}>
                        <Input id="trade_licence" value={form.data.trade_licence} onChange={(event) => form.setData('trade_licence', event.target.value)} required />
                    </Field>
                    <Field label="TIN" htmlFor="tin" error={form.errors.tin} hint={t('12 digits')}>
                        <Input id="tin" inputMode="numeric" value={form.data.tin} onChange={(event) => form.setData('tin', event.target.value.replace(/\D/g, '').slice(0, 12))} required />
                    </Field>
                    <Field label={t('BIN (optional)')} htmlFor="bin" error={form.errors.bin}>
                        <Input id="bin" inputMode="numeric" value={form.data.bin} onChange={(event) => form.setData('bin', event.target.value)} />
                    </Field>
                </div>
                <FileField id="trade_licence_file" label={t('Trade licence')} current={organization.documents.trade_licence} error={form.errors.trade_licence_file} onChange={(file) => form.setData('trade_licence_file', file)} />
                <FileField id="owner_nid_file" label={t('Owner NID (front and back)')} current={organization.documents.owner_nid} error={form.errors.owner_nid_file} onChange={(file) => form.setData('owner_nid_file', file)} />
                <FileField id="tin_certificate_file" label={t('TIN certificate (optional)')} current={organization.documents.tin_certificate} error={form.errors.tin_certificate_file} onChange={(file) => form.setData('tin_certificate_file', file)} />
                <p className="text-xs text-muted-foreground">{t('Documents are stored privately and only seen by our verification team.')}</p>
            </div>
            <StepActions step="verification" processing={form.processing} submitLabel={t('Submit for review')} />
        </form>
    );
}

export default function Onboarding({ staffNotice, step, progress, organization, defaults }: Props) {
    const { t } = useTrans();
    const labels: Record<Step, string> = {
        organization: t('Organizer'),
        verification: t('Verification'),
    };

    let content: ReactNode = <OrganizationStep organization={organization} defaults={defaults} />;

    if (organization && step === 'verification') {
        content = <VerificationStep organization={organization} />;
    }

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
                <p className="text-sm font-semibold text-primary">{t('Start selling in 2 steps')}</p>
                <h1 className="mt-1 text-2xl font-bold tracking-tight sm:text-3xl">{t('Set up your organizer account')}</h1>
                <div className="mt-6">
                    <Stepper steps={STEPS.map((key) => labels[key])} current={STEPS.indexOf(step)} />
                </div>
                <Card className="mt-6 p-5 sm:p-8">{content}</Card>
                <p className="mt-4 text-center text-xs text-muted-foreground">
                    {Object.values(progress).filter(Boolean).length} / {STEPS.length} {t('steps done')}
                </p>
            </main>
            )}
            <FlashToasts />
            <Toaster position="top-center" richColors />
        </div>
    );
}
