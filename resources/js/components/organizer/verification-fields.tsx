import { FileCheck2, Upload } from 'lucide-react';
import { useState } from 'react';
import { Field, Input } from '@/components/ui/input';
import { useTrans } from '@/hooks/use-trans';
import { cn } from '@/lib/utils';

export interface KycDetails {
    legal_name: string | null;
    trade_licence: string | null;
    tin: string | null;
    bin: string | null;
    status: 'pending' | 'verified' | 'rejected';
    notes: string | null;
    documents: Record<'trade_licence' | 'owner_nid' | 'tin_certificate', string | null>;
}

export interface VerificationData {
    legal_name: string;
    trade_licence: string;
    tin: string;
    bin: string;
    trade_licence_file: File | null;
    owner_nid_file: File | null;
    tin_certificate_file: File | null;
}

/**
 * Reuse the saved business details when editing. Leave file inputs empty so existing
 * documents stay in place until replacements are selected.
 */
export function initialVerificationData(kyc: KycDetails | null): VerificationData {
    return {
        legal_name: kyc?.legal_name ?? '',
        trade_licence: kyc?.trade_licence ?? '',
        tin: kyc?.tin ?? '',
        bin: kyc?.bin ?? '',
        trade_licence_file: null,
        owner_nid_file: null,
        tin_certificate_file: null,
    };
}

const MAX_FILE_BYTES = 5 * 1024 * 1024;
const FILE_TYPES = ['image/jpeg', 'image/png', 'image/webp', 'application/pdf'];

function FileField({ id, label, hint, current, error: serverError, onChange }: { id: string; label: string; hint?: string; current: string | null; error?: string; onChange: (file: File | null) => void }) {
    const { t } = useTrans();
    const [chosen, setChosen] = useState<string | null>(null);
    const [rejected, setRejected] = useState<string | null>(null);
    const error = rejected ?? serverError;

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
                <span className={cn('min-w-0 flex-1', (chosen || current) && 'truncate')}>{chosen ?? current ?? t('Choose a file (JPG, PNG or PDF, up to 5 MB)')}</span>
                {(chosen || current) && <span className="shrink-0 font-medium text-primary">{t('Replace')}</span>}
                <input
                    id={id}
                    type="file"
                    accept={FILE_TYPES.join(',')}
                    aria-invalid={Boolean(error)}
                    className="sr-only"
                    onChange={(event) => {
                        let file = event.target.files?.[0] ?? null;

                        // Say so now rather than after uploading the whole form.
                        if (file && (file.size > MAX_FILE_BYTES || !FILE_TYPES.includes(file.type))) {
                            setRejected(file.size > MAX_FILE_BYTES ? t('This file is larger than 5 MB. Choose a smaller one.') : t('Choose a JPG, PNG, WebP or PDF file.'));
                            event.target.value = '';
                            file = null;
                        } else {
                            setRejected(null);
                        }

                        setChosen(file?.name ?? null);
                        onChange(file);
                    }}
                />
            </label>
        </Field>
    );
}

interface Props {
    data: VerificationData;
    errors: Partial<Record<keyof VerificationData, string>>;
    onChange: (changes: Partial<VerificationData>) => void;
    documents?: KycDetails['documents'];
}

/** Business details and documents; the page around it owns the form. */
export function VerificationFields({ data, errors, onChange, documents }: Props) {
    const { t } = useTrans();

    return (
        <>
            <Field label={t('Legal business name')} htmlFor="legal_name" error={errors.legal_name} hint={t('As written on your trade licence.')}>
                <Input id="legal_name" value={data.legal_name} onChange={(event) => onChange({ legal_name: event.target.value })} aria-invalid={Boolean(errors.legal_name)} required />
            </Field>
            <Field label={t('Trade licence no.')} htmlFor="trade_licence" error={errors.trade_licence}>
                <Input id="trade_licence" value={data.trade_licence} onChange={(event) => onChange({ trade_licence: event.target.value })} aria-invalid={Boolean(errors.trade_licence)} required />
            </Field>
            <div className="grid items-start gap-5 sm:grid-cols-2">
                <Field label="TIN" htmlFor="tin" error={errors.tin} hint={t('12 digits')}>
                    <Input id="tin" inputMode="numeric" value={data.tin} onChange={(event) => onChange({ tin: event.target.value.replace(/\D/g, '').slice(0, 12) })} aria-invalid={Boolean(errors.tin)} required />
                </Field>
                <Field label={t('BIN (optional)')} htmlFor="bin" error={errors.bin}>
                    <Input id="bin" inputMode="numeric" value={data.bin} onChange={(event) => onChange({ bin: event.target.value })} aria-invalid={Boolean(errors.bin)} />
                </Field>
            </div>
            <FileField id="trade_licence_file" label={t('Trade licence')} current={documents?.trade_licence ?? null} error={errors.trade_licence_file} onChange={(file) => onChange({ trade_licence_file: file })} />
            <FileField id="owner_nid_file" label={t('Owner NID (front and back)')} hint={t('Put both sides in one photo or PDF.')} current={documents?.owner_nid ?? null} error={errors.owner_nid_file} onChange={(file) => onChange({ owner_nid_file: file })} />
            <FileField id="tin_certificate_file" label={t('TIN certificate (optional)')} current={documents?.tin_certificate ?? null} error={errors.tin_certificate_file} onChange={(file) => onChange({ tin_certificate_file: file })} />
            <p className="text-xs text-muted-foreground">{t('Documents are stored privately and only seen by our verification team.')}</p>
        </>
    );
}
