import type { ComponentProps } from 'react';
import { cn } from '@/lib/utils';

export function Input({ className, type = 'text', ...props }: ComponentProps<'input'>) {
    return (
        <input
            type={type}
            className={cn(
                'flex h-11 w-full min-w-0 rounded-lg border border-input bg-background px-3.5 text-base shadow-xs transition-colors outline-none placeholder:text-muted-foreground focus-visible:border-ring focus-visible:ring-3 focus-visible:ring-ring/25 disabled:cursor-not-allowed disabled:opacity-50 aria-invalid:border-destructive sm:text-sm',
                className,
            )}
            {...props}
        />
    );
}

export function Label({ className, ...props }: ComponentProps<'label'>) {
    return <label className={cn('text-sm font-medium leading-tight', className)} {...props} />;
}

export function NativeSelect({ className, children, ...props }: ComponentProps<'select'>) {
    return (
        <select
            className={cn(
                'h-11 w-full appearance-none rounded-lg border border-input bg-background select-chevron pr-9 pl-3.5 text-base outline-none focus-visible:border-ring focus-visible:ring-3 focus-visible:ring-ring/25 sm:text-sm',
                className,
            )}
            {...props}
        >
            {children}
        </select>
    );
}

/**
 * Connect the label to the child input using its ID. Show a validation error in place of
 * the hint until the field is corrected.
 */
export function Field({ label, hint, error, children, htmlFor }: { label: string; hint?: string; error?: string; htmlFor: string; children: React.ReactNode }) {
    return (
        <div className="grid min-w-0 grid-cols-1 gap-2">
            <Label htmlFor={htmlFor}>{label}</Label>
            {children}
            {error ? <p className="text-sm text-destructive">{error}</p> : hint ? <p className="text-sm text-muted-foreground">{hint}</p> : null}
        </div>
    );
}
