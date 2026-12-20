import { Eye } from 'lucide-react';
import { useTrans } from '@/hooks/use-trans';
import { cn } from '@/lib/utils';

/**
 * Explain why this page is read-only for a manager who lacks permission to make changes.
 */
export function ViewOnlyNotice({ className }: { className?: string }) {
    const { t } = useTrans();

    return (
        <p className={cn('flex items-center gap-2 rounded-xl border border-dashed bg-muted/40 px-4 py-3 text-sm text-muted-foreground', className)}>
            <Eye className="size-4 shrink-0" aria-hidden />
            {t('View only. Ask an owner to make changes.')}
        </p>
    );
}
