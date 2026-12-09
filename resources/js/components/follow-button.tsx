import { Link, router, usePage } from '@inertiajs/react';
import { Bell, BellRing } from 'lucide-react';
import { useState } from 'react';
import { Button, buttonVariants } from '@/components/ui/button';
import { useTrans } from '@/hooks/use-trans';
import { cn } from '@/lib/utils';
import type { SharedProps } from '@/types';

/**
 * Follow an organizer to hear about their new events. Guests are sent to log in first.
 */
export function FollowButton({ slug, following, size = 'sm', className }: { slug: string; following: boolean; size?: 'sm' | 'default'; className?: string }) {
    const { t } = useTrans();
    const { auth } = usePage<SharedProps>().props;
    const [busy, setBusy] = useState(false);

    if (!auth.user) {
        return (
            <Link href={route('login')} className={cn(buttonVariants({ variant: 'outline', size }), className)}>
                <Bell /> {t('Follow')}
            </Link>
        );
    }

    const toggle = () => {
        const options = { preserveScroll: true, onStart: () => setBusy(true), onFinish: () => setBusy(false) };

        if (following) {
            router.delete(route('organizers.unfollow', slug), options);
        } else {
            router.post(route('organizers.follow', slug), {}, options);
        }
    };

    return (
        <Button variant={following ? 'secondary' : 'outline'} size={size} className={className} onClick={toggle} disabled={busy} aria-pressed={following}>
            {following ? <BellRing /> : <Bell />} {following ? t('Following') : t('Follow')}
        </Button>
    );
}
