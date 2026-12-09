import type { ComponentProps } from 'react';
import { Input } from '@/components/ui/input';
import { cn } from '@/lib/utils';

/**
 * One field for a 6-digit SMS code. A single input (rather than six boxes)
 * keeps paste and the phone's one-time-code autofill working.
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
