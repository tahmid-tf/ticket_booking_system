import { useForm } from '@inertiajs/react';
import { ArrowRight, X } from 'lucide-react';
import { useState } from 'react';
import { RichTextEditor } from '@/components/rich-text-editor';
import { Button } from '@/components/ui/button';
import { Field, Input, NativeSelect } from '@/components/ui/input';
import { useAutosave } from '@/hooks/use-autosave';
import { useTrans } from '@/hooks/use-trans';
import type { EditorProps } from '@/lib/events';
import { CoverCropper } from './cover-cropper';
import { SectionCard, StepFooter } from './shared';

type BasicsForm = {
    title: string;
    category_id: number | '';
    summary: string;
    description: string;
    tags: string[];
    lineup: string[];
    visibility: 'public' | 'unlisted' | 'private';
};

function ChipInput({ id, values, onChange, placeholder, max }: { id: string; values: string[]; onChange: (values: string[]) => void; placeholder: string; max: number }) {
    const { t } = useTrans();
    const [draft, setDraft] = useState('');

    /**
     * Accept a comma as the end of an entry and ignore duplicates or extra values beyond
     * the field limit.
     */
    const add = () => {
        const value = draft.trim().replace(/,$/, '');

        if (value && !values.includes(value) && values.length < max) {
            onChange([...values, value]);
        }

        setDraft('');
    };

    return (
        <div className="flex flex-wrap items-center gap-2 rounded-lg border border-input bg-background p-2 focus-within:border-ring focus-within:ring-3 focus-within:ring-ring/25">
            {values.map((value) => (
                <span key={value} className="inline-flex items-center gap-1 rounded-full bg-secondary px-2.5 py-1 text-xs font-medium">
                    {value}
                    <button type="button" onClick={() => onChange(values.filter((item) => item !== value))} aria-label={t('Remove :item', { item: value })}>
                        <X className="size-3" />
                    </button>
                </span>
            ))}
            <input
                id={id}
                value={draft}
                onChange={(event) => setDraft(event.target.value)}
                onKeyDown={(event) => {
                    if (event.key === 'Enter' || event.key === ',') {
                        event.preventDefault();
                        add();
                    } else if (event.key === 'Backspace' && draft === '' && values.length > 0) {
                        onChange(values.slice(0, -1));
                    }
                }}
                onBlur={add}
                placeholder={values.length < max ? placeholder : ''}
                disabled={values.length >= max}
                className="min-w-32 flex-1 bg-transparent px-1 text-sm outline-none"
            />
        </div>
    );
}

/**
 * Create the event draft first. Once it has an ID, edits to the basic details save
 * automatically.
 */
export function BasicsStep({ event, categories, canManage = true }: EditorProps) {
    const { t } = useTrans();
    const form = useForm<BasicsForm>({
        title: event?.title ?? '',
        category_id: event?.category_id ?? '',
        summary: event?.summary ?? '',
        description: event?.description ?? '',
        tags: event?.tags ?? [],
        lineup: event?.lineup ?? [],
        visibility: event?.visibility ?? 'public',
    });
    const { status } = useAutosave(form, event ? route('organizer.events.basics', event.ulid) : null, { enabled: canManage });
    const { data, setData, errors } = form;

    const create = () => form.post(route('organizer.events.store'));

    return (
        <fieldset disabled={!canManage} className="grid min-w-0 grid-cols-1 gap-6">
            <SectionCard title={t('The basics')} description={t('What is it, and why should people come?')}>
                <Field label={t('Event title')} htmlFor="title" error={errors.title}>
                    <Input id="title" value={data.title} onChange={(e) => setData('title', e.target.value)} maxLength={120} placeholder={t('e.g. Dhaka Jazz Night 2027')} aria-invalid={!!errors.title} autoFocus={!event} />
                </Field>
                <div className="grid gap-5 sm:grid-cols-2">
                    <Field label={t('Category')} htmlFor="category" error={errors.category_id}>
                        <NativeSelect id="category" value={data.category_id} onChange={(e) => setData('category_id', e.target.value ? Number(e.target.value) : '')} aria-invalid={!!errors.category_id}>
                            <option value="">{t('Choose a category')}</option>
                            {categories.map((category) => (
                                <option key={category.id} value={category.id}>
                                    {category.name}
                                </option>
                            ))}
                        </NativeSelect>
                    </Field>
                    <Field label={t('Who can find it')} htmlFor="visibility" hint={t('Unlisted events are only reachable by link.')}>
                        <NativeSelect id="visibility" value={data.visibility} onChange={(e) => setData('visibility', e.target.value as BasicsForm['visibility'])}>
                            <option value="public">{t('Public: listed in search')}</option>
                            <option value="unlisted">{t('Unlisted: anyone with the link')}</option>
                            <option value="private">{t('Private: invite only')}</option>
                        </NativeSelect>
                    </Field>
                </div>
                {!event && (
                    <div className="flex justify-end">
                        <Button type="button" onClick={create} disabled={form.processing || !data.title || !data.category_id}>
                            {t('Create draft and continue')} <ArrowRight />
                        </Button>
                    </div>
                )}
            </SectionCard>

            {event && (
                <>
                    <SectionCard title={t('Cover image (optional)')} description={t('Shown on the event page, in search and when shared.')}>
                        <CoverCropper eventUlid={event.ulid} coverUrl={event.cover_url} title={data.title} hue={categories.find((item) => item.id === Number(data.category_id))?.hue} error={errors['cover' as keyof BasicsForm]} disabled={!canManage} />
                    </SectionCard>

                    <SectionCard title={t('Description')}>
                        <Field label={t('Short summary')} htmlFor="summary" hint={t(':count characters left. Shown on event cards.', { count: 300 - data.summary.length })} error={errors.summary}>
                            <Input id="summary" value={data.summary} onChange={(e) => setData('summary', e.target.value)} maxLength={300} />
                        </Field>
                        <Field label={t('Full description')} htmlFor="description" hint={t('At least 20 characters. Shown on the event page.')} error={errors.description}>
                            <RichTextEditor id="description" value={data.description} onChange={(html) => setData('description', html)} placeholder={t('Tell buyers what to expect: line-up, schedule, age limits, what to bring…')} invalid={!!errors.description} />
                        </Field>
                        <div className="grid gap-5 sm:grid-cols-2">
                            <Field label={t('Tags')} htmlFor="tags" hint={t('Press Enter after each tag. Up to 10.')}>
                                <ChipInput id="tags" values={data.tags} onChange={(tags) => setData('tags', tags)} placeholder={t('e.g. jazz, live music')} max={10} />
                            </Field>
                            <Field label={t('Line-up (optional)')} htmlFor="lineup" hint={t('Performers or speakers.')}>
                                <ChipInput id="lineup" values={data.lineup} onChange={(lineup) => setData('lineup', lineup)} placeholder={t('Add a name')} max={30} />
                            </Field>
                        </div>
                    </SectionCard>

                    <StepFooter step="basics" ulid={event.ulid} status={status} />
                </>
            )}
        </fieldset>
    );
}
