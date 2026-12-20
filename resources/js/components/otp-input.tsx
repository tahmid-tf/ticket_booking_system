import type { ComponentProps } from 'react';
import { Input } from '@/components/ui/input';
import { cn } from '@/lib/utils';

/**
 * Use one input for all six digits so buyers can paste a code or use SMS autofill.
 */
export function OtpInput({ value, onChange, className, ...props }: Omit<ComponentProps<'input'>, 'onChange' | 'value'> & { value: string; onChange: (value: string) => void }) {
    return (
        <Input
            inputMode="numeric"
            autoComplete="one-time-code"
            pattern="[0-9]*"
            maxLength={6}
            value={value}
            onChange={(event) => onChange(event.target.value.replace(/\D/g, '').slice(0, 6))}
            className={cn('h-14 text-center font-mono text-2xl tracking-[0.5em] sm:text-2xl', className)}
            {...props}
        />
    );
}
