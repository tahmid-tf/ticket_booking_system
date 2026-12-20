import { Check, Minus, Plus } from 'lucide-react';
import { useEffect, useState } from 'react';
import { cn } from '@/lib/utils';

/**
 * Let buyers adjust the ticket count within the limits supplied by the parent form.
 */
export function QuantityStepper({ value, onChange, min = 0, max = 10, label }: { value: number; onChange: (value: number) => void; min?: number; max?: number; label: string }) {
    return (
        <div className="inline-flex items-center rounded-lg border" role="group" aria-label={label}>
            <button
                type="button"
                className="grid size-10 place-items-center rounded-l-lg hover:bg-muted disabled:opacity-40"
                onClick={() => onChange(Math.max(min, value - 1))}
                disabled={value <= min}
                aria-label={`Decrease ${label}`}
            >
                <Minus className="size-4" />
            </button>
            <output className="w-9 text-center font-semibold tabular-nums" aria-live="polite">
                {value}
            </output>
            <button
                type="button"
                className="grid size-10 place-items-center rounded-r-lg hover:bg-muted disabled:opacity-40"
                onClick={() => onChange(Math.min(max, value + 1))}
                disabled={value >= max}
                aria-label={`Increase ${label}`}
            >
                <Plus className="size-4" />
            </button>
        </div>
    );
}

export function Stepper({ steps, current }: { steps: string[]; current: number }) {
    return (
        <ol className="flex items-center gap-2" aria-label="Progress">
            {steps.map((step, index) => {
                const done = index < current;
                const active = index === current;

                return (
                    <li key={step} className="flex flex-1 items-center gap-2" aria-current={active ? 'step' : undefined}>
                        <span
                            className={cn(
                                'grid size-7 shrink-0 place-items-center rounded-full text-xs font-bold',
                                done && 'bg-primary text-primary-foreground',
                                active && 'bg-primary/15 text-primary ring-2 ring-primary',
                                !done && !active && 'bg-muted text-muted-foreground',
                            )}
                        >
                            {done ? <Check className="size-4" /> : index + 1}
                        </span>
                        <span className={cn('hidden text-sm font-medium sm:inline', !active && 'text-muted-foreground')}>{step}</span>
                        {index < steps.length - 1 && <span className={cn('h-px flex-1', done ? 'bg-primary' : 'bg-border')} />}
                    </li>
                );
            })}
        </ol>
    );
}

/** Counts down from `seconds`; used for checkout inventory holds. */
export function CountdownTimer({ seconds, onExpire, className }: { seconds: number; onExpire?: () => void; className?: string }) {
    const [remaining, setRemaining] = useState(seconds);

    useEffect(() => {
        if (remaining <= 0) {
            onExpire?.();
            return;
        }

        const id = window.setTimeout(() => setRemaining((value) => value - 1), 1000);

        return () => window.clearTimeout(id);
    }, [remaining, onExpire]);

    const minutes = Math.floor(remaining / 60);
    const secs = String(remaining % 60).padStart(2, '0');

    return (
        <time className={cn('font-semibold tabular-nums', remaining < 60 && 'text-destructive', className)} aria-live="off">
            {minutes}:{secs}
        </time>
    );
}

export function Toggle({ checked, onChange, label }: { checked: boolean; onChange: (checked: boolean) => void; label: string }) {
    return (
        <button
            type="button"
            role="switch"
            aria-checked={checked}
            aria-label={label}
            onClick={() => onChange(!checked)}
            className={cn('relative inline-flex h-6 w-11 shrink-0 rounded-full transition-colors', checked ? 'bg-primary' : 'bg-input')}
        >
            <span className={cn('absolute top-0.5 left-0.5 size-5 rounded-full bg-white shadow transition-transform', checked && 'translate-x-5')} />
        </button>
    );
}
