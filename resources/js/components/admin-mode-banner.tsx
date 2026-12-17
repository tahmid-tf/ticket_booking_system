import { router, usePage } from '@inertiajs/react';
import { ShieldAlert } from 'lucide-react';
import { Button } from '@/components/ui/button';
import { useTrans } from '@/hooks/use-trans';
import type { SharedProps } from '@/types';

/**
 * Shown on every organizer page while a platform admin works inside an
 * organization, so it is always clear whose data is being changed.
 */
export function AdminModeBanner() {
    const { adminMode } = usePage<SharedProps>().props;
    const { t } = useTrans();

    if (!adminMode) {
        return null;
    }

    return (
        <div className="sticky top-0 z-50 bg-violet-600 text-white" role="status">
            <div className="mx-auto flex max-w-7xl items-center gap-3 px-4 py-2 text-sm">
                <ShieldAlert className="size-4 shrink-0" aria-hidden />
                <p className="flex-1">
                    {t('Admin mode: you are working in :organization with full owner access. Every change is recorded in the audit log.', { organization: adminMode.organization })}
                </p>
                <Button size="sm" variant="outline" className="border-white/40 bg-transparent text-white hover:bg-white/15" onClick={() => router.delete(route('organizer.admin-mode.destroy'))}>
                    {t('Back to admin panel')}
                </Button>
            </div>
        </div>
    );
}
