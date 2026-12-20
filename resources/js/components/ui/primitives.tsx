import { cva, type VariantProps } from 'class-variance-authority';
import type { ComponentProps, ReactNode } from 'react';
import { cn } from '@/lib/utils';

const badgeVariants = cva('inline-flex items-center gap-1 rounded-full px-2.5 py-0.5 text-xs font-semibold whitespace-nowrap [&_svg]:size-3', {
    variants: {
        variant: {
            default: 'bg-primary text-primary-foreground',
            secondary: 'bg-secondary text-secondary-foreground',
            outline: 'border text-foreground',
            success: 'bg-success/15 text-success',
            warning: 'bg-warning/20 text-foreground',
            destructive: 'bg-destructive/15 text-destructive',
            accent: 'bg-accent text-accent-foreground',
        },
    },
    defaultVariants: { variant: 'default' },
});

export function Badge({ className, variant, ...props }: ComponentProps<'span'> & VariantProps<typeof badgeVariants>) {
    return <span className={cn(badgeVariants({ variant }), className)} {...props} />;
}

export function Card({ className, ...props }: ComponentProps<'div'>) {
    return <div className={cn('rounded-xl border bg-card text-card-foreground', className)} {...props} />;
}

export function Skeleton({ className, ...props }: ComponentProps<'div'>) {
    return <div className={cn('animate-pulse rounded-lg bg-muted', className)} {...props} />;
}

export function Separator({ className }: { className?: string }) {
    return <hr className={cn('border-border', className)} />;
}

export function EmptyState({ icon, title, body, action }: { icon: ReactNode; title: string; body?: string; action?: ReactNode }) {
    return (
        <div className="flex flex-col items-center rounded-xl border border-dashed px-6 py-14 text-center">
            <div className="grid size-12 place-items-center rounded-full bg-muted text-muted-foreground [&_svg]:size-6">{icon}</div>
            <h3 className="mt-4 font-semibold">{title}</h3>
            {body && <p className="mt-1 max-w-sm text-sm text-muted-foreground">{body}</p>}
            {action && <div className="mt-6">{action}</div>}
        </div>
    );
}

/**
 * Show a metric and its optional change. The caller decides whether a change is positive
 * because a lower value can be better for some metrics.
 */
export function StatCard({ label, value, delta, icon }: { label: string; value: string; delta?: { value: string; positive: boolean }; icon?: ReactNode }) {
    return (
        <Card className="p-4 sm:p-5">
            <div className="flex items-start justify-between gap-2 text-sm text-muted-foreground">
                <span className="leading-snug">{label}</span>
                {icon && <span className="mt-0.5 shrink-0 [&_svg]:size-4">{icon}</span>}
            </div>
            <p className="mt-2 text-xl font-bold tracking-tight tabular-nums sm:text-2xl">{value}</p>
            {delta && <p className={cn('mt-1 text-xs font-medium', delta.positive ? 'text-success' : 'text-destructive')}>{delta.value}</p>}
        </Card>
    );
}

export function SectionHeading({ title, action, className }: { title: string; action?: ReactNode; className?: string }) {
    return (
        <div className={cn('mb-4 flex items-end justify-between gap-4', className)}>
            <h2 className="text-xl font-bold tracking-tight sm:text-2xl">{title}</h2>
            {action}
        </div>
    );
}
