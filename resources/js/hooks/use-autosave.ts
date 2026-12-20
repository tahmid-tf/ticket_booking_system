import { router, type InertiaFormProps } from '@inertiajs/react';
import { useEffect, useRef, useState } from 'react';

export type AutosaveStatus = 'idle' | 'pending' | 'saving' | 'saved' | 'error';

interface AutosaveOptions {
    /** Delay after the last change before saving. */
    delay?: number;
    enabled?: boolean;
    /** Called after each successful save, e.g. to copy new row ids back into the form. */
    onSaved?: (props: Record<string, unknown>) => void;
}

/**
 * Save the current wizard step after a pause in typing. If the user tries to leave with
 * unsaved changes, wait for a successful save before continuing.
 */
export function useAutosave<T extends Record<string, any>>(form: InertiaFormProps<T>, url: string | null, { delay = 1200, enabled = true, onSaved }: AutosaveOptions = {}) {
    const serialized = JSON.stringify(form.data);
    const lastSaved = useRef(serialized);
    const [status, setStatus] = useState<AutosaveStatus>('idle');
    const onSavedRef = useRef(onSaved);
    onSavedRef.current = onSaved;
    const saving = useRef(false);
    const leavingTo = useRef<URL | null>(null);

    /**
     * Track the exact form snapshot sent with this request so edits made while it runs
     * still count as changes. Resume a deferred page visit only after a successful save.
     */
    const save = (snapshot = serialized) => {
        if (!url) {
            return;
        }

        setStatus('saving');
        saving.current = true;
        let saved = false;
        form.put(url, {
            preserveScroll: true,
            preserveState: true,
            only: ['event', 'checklist', 'flash', 'errors'],
            onSuccess: (page) => {
                saved = true;
                lastSaved.current = snapshot;
                setStatus('saved');
                onSavedRef.current?.(page.props as Record<string, unknown>);
            },
            onError: () => {
                // Treat this version as attempted so the debounce timer waits
                // for an edit before resubmitting the same invalid fields.
                lastSaved.current = snapshot;
                setStatus('error');
            },
            onFinish: () => {
                saving.current = false;
                const next = leavingTo.current;
                leavingTo.current = null;

                if (saved && next) {
                    router.visit(next);
                }
            },
        });
    };

    const latest = useRef({ serialized, save, active: enabled && url !== null });
    latest.current = { serialized, save, active: enabled && url !== null };

    useEffect(
        () =>
            router.on('before', (event) => {
                const { visit } = event.detail;
                const isLeaving = visit.method === 'get' && !visit.prefetch && visit.only.length === 0 && visit.except.length === 0;
                const { active, serialized: current, save: saveCurrent } = latest.current;

                if (!active || !isLeaving || (current === lastSaved.current && !saving.current)) {
                    return;
                }

                event.preventDefault();
                leavingTo.current = visit.url;

                if (!saving.current) {
                    saveCurrent(current);
                }
            }),
        [],
    );

    useEffect(() => {
        if (!enabled || !url || serialized === lastSaved.current || form.processing) {
            return;
        }

        setStatus('pending');
        const timer = window.setTimeout(() => save(serialized), delay);

        return () => window.clearTimeout(timer);
        // eslint-disable-next-line react-hooks/exhaustive-deps
    }, [serialized, enabled, url, form.processing]);

    useEffect(() => {
        const warn = (event: BeforeUnloadEvent) => {
            if (JSON.stringify(form.data) !== lastSaved.current) {
                event.preventDefault();
            }
        };

        window.addEventListener('beforeunload', warn);

        return () => window.removeEventListener('beforeunload', warn);
    }, [form.data]);

    return { status, saveNow: () => save(serialized), isClean: serialized === lastSaved.current && !form.processing };
}
