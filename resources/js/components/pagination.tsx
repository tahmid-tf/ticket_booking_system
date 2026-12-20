import { Link } from '@inertiajs/react';
import { useTrans } from '@/hooks/use-trans';
import { cn } from '@/lib/utils';

/** Laravel's length-aware paginator, as Inertia receives it. */
export interface Paginated<T> {
    data: T[];
    current_page: number;
    last_page: number;
    from: number | null;
    to: number | null;
    total: number;
    prev_page_url: string | null;
    next_page_url: string | null;
}

/**
 * Use the previous and next URLs supplied by the server and preserve scroll position when
 * switching pages.
 */
export function Pagination({ page, className }: { page: Paginated<unknown>; className?: string }) {
    const { t } = useTrans();

    if (page.last_page <= 1) {
        return null;
    }

    const linkClass = 'rounded-lg border px-3 py-1.5 text-sm font-medium hover:bg-muted';

    return (
        <nav className={cn('flex items-center justify-between gap-3', className)} aria-label={t('Pagination')}>
            <p className="text-sm text-muted-foreground">{t(':from–:to of :total', { from: page.from ?? 0, to: page.to ?? 0, total: page.total })}</p>
            <div className="flex gap-2">
                {page.prev_page_url ? (
                    <Link href={page.prev_page_url} preserveScroll className={linkClass} rel="prev">
                        {t('Previous')}
                    </Link>
                ) : (
                    <span className={cn(linkClass, 'pointer-events-none opacity-40')}>{t('Previous')}</span>
                )}
                {page.next_page_url ? (
                    <Link href={page.next_page_url} preserveScroll className={linkClass} rel="next">
                        {t('Next')}
                    </Link>
                ) : (
                    <span className={cn(linkClass, 'pointer-events-none opacity-40')}>{t('Next')}</span>
                )}
            </div>
        </nav>
    );
}
