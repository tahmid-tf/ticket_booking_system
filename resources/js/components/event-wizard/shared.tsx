import { router } from '@inertiajs/react';
import { AlertCircle, ArrowLeft, ArrowRight, Check, Loader2 } from 'lucide-react';
import { lazy, Suspense, useEffect, useState, type ReactNode } from 'react';
import { Button } from '@/components/ui/button';
import { Card, Skeleton } from '@/components/ui/primitives';
import type { AutosaveStatus } from '@/hooks/use-autosave';
import { useTrans } from '@/hooks/use-trans';
import { WIZARD_STEPS, type WizardStep } from '@/lib/events';
import { cn } from '@/lib/utils';

export const VenueMap = lazy(() => import('./venue-map'));

/** Renders the Leaflet map only in the browser. */
export function ClientMap(props: React.ComponentProps<typeof VenueMap>) {
    const [mounted, setMounted] = useState(false);

    useEffect(() => setMounted(true), []);

    const fallback = <Skeleton className={cn('min-h-60', props.className)} />;

    return mounted ? (
        <Suspense fallback={fallback}>
            <VenueMap {...props} />
        </Suspense>
    ) : (
        fallback
    );
}

export function SectionCard({ title, description, children, action }: { title: string; description?: string; children: ReactNode; action?: ReactNode }) {
    return (
        <Card className="p-5 sm:p-6">
            <div className="mb-5 flex flex-wrap items-start justify-between gap-3">
                <div>
                    <h2 className="font-semibold">{title}</h2>
                    {description && <p className="mt-1 text-sm text-muted-foreground">{description}</p>}
                </div>
                {action}
            </div>
            <div className="grid grid-cols-1 gap-5">{children}</div>
        </Card>
    );
}

export function SaveIndicator({ status }: { status: AutosaveStatus }) {
    const { t } = useTrans();

    const content: Record<AutosaveStatus, ReactNode> = {
        idle: null,
        pending: <span className="text-muted-foreground">{t('Unsaved changes')}</span>,
        saving: (
            <span className="inline-flex items-center gap-1.5 text-muted-foreground">
                <Loader2 className="size-3.5 animate-spin" /> {t('Saving…')}
            </span>
        ),
        saved: (
            <span className="inline-flex items-center gap-1.5 text-success">
                <Check className="size-3.5" /> {t('All changes saved')}
            </span>
        ),
        error: (
            <span className="inline-flex items-center gap-1.5 text-destructive">
                <AlertCircle className="size-3.5" /> {t('Fix the highlighted fields to save')}
            </span>
        ),
    };

    return (
        <p className="text-sm" role="status" aria-live="polite">
            {content[status]}
        </p>
    );
}

/**
 * Back / continue buttons. Continue saves pending changes first.
 */
export function StepFooter({ step, ulid, status, onContinue, continueLabel, busy }: { step: WizardStep; ulid: string | null; status?: AutosaveStatus; onContinue?: () => void; continueLabel?: string; busy?: boolean }) {
    const { t } = useTrans();
    const index = WIZARD_STEPS.indexOf(step);
    const previous = WIZARD_STEPS[index - 1];
    const next = WIZARD_STEPS[index + 1];

    return (
        <div className="sticky bottom-0 z-10 -mx-4 flex items-center gap-3 border-t bg-background/90 px-4 py-3 backdrop-blur sm:-mx-6 sm:px-6">
            {previous && ulid && (
                <Button type="button" variant="ghost" onClick={() => router.visit(route('organizer.events.edit', [ulid, previous]))}>
                    <ArrowLeft /> {t('Back')}
                </Button>
            )}
            <div className="ml-auto flex items-center gap-4">
                {status && <SaveIndicator status={status} />}
                {(next || onContinue) && (
                    <Button type="button" onClick={onContinue ?? (() => ulid && router.visit(route('organizer.events.edit', [ulid, next])))} disabled={busy}>
                        {continueLabel ?? t('Continue')} <ArrowRight />
                    </Button>
                )}
            </div>
        </div>
    );
}

export function CheckboxRow({ checked, onChange, label, hint, disabled }: { checked: boolean; onChange: (checked: boolean) => void; label: string; hint?: string; disabled?: boolean }) {
    return (
        <label className={cn('flex items-start gap-3 text-sm', disabled && 'opacity-60')}>
            <input type="checkbox" className="mt-0.5 size-4 accent-primary" checked={checked} disabled={disabled} onChange={(event) => onChange(event.target.checked)} />
            <span>
                <span className="font-medium">{label}</span>
                {hint && <span className="mt-0.5 block text-muted-foreground">{hint}</span>}
            </span>
        </label>
    );
}

export function InlineError({ message }: { message?: string }) {
    return message ? <p className="text-sm text-destructive">{message}</p> : null;
}
