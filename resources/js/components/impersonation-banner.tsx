import { router, usePage } from '@inertiajs/react';
import { UserRoundCog } from 'lucide-react';
import { Button } from '@/components/ui/button';
import { useTrans } from '@/hooks/use-trans';
import type { SharedProps } from '@/types';

/**
 * Shown on every page while a platform admin is signed in as someone else.
 */
export function ImpersonationBanner() {
    const { impersonating } = usePage<SharedProps>().props;
    const { t } = useTrans();

    if (!impersonating) {
        return null;
    }

    return (
        <div className="sticky top-0 z-50 bg-amber-400 text-amber-950" role="status">
            <div className="mx-auto flex max-w-7xl items-center gap-3 px-4 py-2 text-sm">
                <UserRoundCog className="size-4 shrink-0" aria-hidden />
                <p className="flex-1">{t('You are signed in as :name. Account, payout and team changes are turned off.', { name: impersonating.name })}</p>
                <Button size="sm" variant="outline" className="border-amber-950/30 bg-transparent text-amber-950 hover:bg-amber-950/10" onClick={() => router.post(route('impersonate.stop'))}>
                    {t('Back to admin')}
                </Button>
            </div>
        </div>
    );
}
