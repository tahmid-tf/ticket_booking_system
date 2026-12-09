import type { InertiaFormProps } from '@inertiajs/react';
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
 * Saves an Inertia form with PUT a moment after the user stops typing.
 * Only the wizard props are reloaded, so the form keeps its local state.
 */
export function useAutosave<T extends Record<string, any>>(form: InertiaFormProps<T>, url: string | null, { delay = 1200, enabled = true, onSaved }: AutosaveOptions = {}) {
    const serialized = JSON.stringify(form.data);
    const lastSaved = useRef(serialized);
    const [status, setStatus] = useState<AutosaveStatus>('idle');
    const onSavedRef = useRef(onSaved);
    onSavedRef.current = onSaved;

    const save = (snapshot = serialized) => {
        if (!url) {
            return;
        }

        setStatus('saving');
        form.put(url, {
            preserveScroll: true,
            preserveState: true,
            only: ['event', 'checklist', 'fees', 'flash', 'errors'],
            onSuccess: (page) => {
                lastSaved.current = snapshot;
                setStatus('saved');
                onSavedRef.current?.(page.props as Record<string, unknown>);
            },
            onError: () => {
                lastSaved.current = snapshot;
                setStatus('error');
            },
        });
    };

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
