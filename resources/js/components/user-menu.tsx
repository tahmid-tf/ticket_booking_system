import { Link, router, usePage } from '@inertiajs/react';
import { LayoutDashboard, LogOut, Settings, Shield, Store, Ticket } from 'lucide-react';
import { buttonVariants } from '@/components/ui/button';
import { Menu, MenuContent, MenuItem, MenuLabel, MenuSeparator, MenuTrigger } from '@/components/ui/menu';
import { useTrans } from '@/hooks/use-trans';
import { cn } from '@/lib/utils';
import type { SharedProps } from '@/types';

export function initials(name: string): string {
    return name
        .split(/\s+/)
        .filter(Boolean)
        .slice(0, 2)
        .map((part) => part[0]?.toUpperCase())
        .join('');
}

/**
 * Offer sign-in to guests. Signed-in users get account actions and a link to their
 * dashboard or organizer setup.
 */
export function UserMenu() {
    const { t } = useTrans();
    const { auth } = usePage<SharedProps>().props;
    const user = auth.user;

    if (!user) {
        return (
            <Link href={route('login')} className={cn(buttonVariants({ variant: 'ghost', size: 'sm' }))}>
                {t('Sign in')}
            </Link>
        );
    }

    return (
        <Menu>
            <MenuTrigger
                className="grid size-9 place-items-center rounded-full bg-accent text-sm font-semibold text-accent-foreground outline-none focus-visible:ring-2 focus-visible:ring-ring"
                aria-label={t('Account menu')}
            >
                {initials(user.name)}
            </MenuTrigger>
            <MenuContent>
                <MenuLabel>
                    <p className="font-semibold">{user.name}</p>
                    {user.email && <p className="truncate text-muted-foreground">{user.email}</p>}
                </MenuLabel>
                <MenuSeparator />
                {!user.has_organization && (
                    <MenuItem onSelect={() => router.visit(route('tickets.index'))}>
                        <Ticket /> {t('My tickets')}
                    </MenuItem>
                )}
                {user.has_organization ? (
                    <MenuItem onSelect={() => router.visit(route('organizer.dashboard'))}>
                        <LayoutDashboard /> {t('Organizer dashboard')}
                    </MenuItem>
                ) : (
                    <MenuItem onSelect={() => router.visit(route('organizer.onboarding'))}>
                        <Store /> {t('Start selling tickets')}
                    </MenuItem>
                )}
                {user.is_admin && (
                    <MenuItem onSelect={() => (window.location.href = '/admin')}>
                        <Shield /> {t('Admin panel')}
                    </MenuItem>
                )}
                <MenuItem onSelect={() => router.visit(route('settings.profile'))}>
                    <Settings /> {t('Settings')}
                </MenuItem>
                <MenuSeparator />
                <MenuItem onSelect={() => router.post(route('logout'))}>
                    <LogOut /> {t('Sign out')}
                </MenuItem>
            </MenuContent>
        </Menu>
    );
}
