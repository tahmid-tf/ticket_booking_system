import { Link, usePage } from '@inertiajs/react';
import { Compass, Home, Menu, Search, Ticket, User } from 'lucide-react';
import { useEffect, useState, type ReactNode } from 'react';
import { Toaster } from 'sonner';
import { FlashToasts } from '@/components/flash-toasts';
import { ImpersonationBanner } from '@/components/impersonation-banner';
import { LocaleSwitcher } from '@/components/locale-switcher';
import { ThemeToggle } from '@/components/theme-toggle';
import { buttonVariants } from '@/components/ui/button';
import { Dialog, DialogContent } from '@/components/ui/overlay';
import { UserMenu } from '@/components/user-menu';
import { useTrans } from '@/hooks/use-trans';
import { cn } from '@/lib/utils';
import type { SharedProps } from '@/types';

export function Logo() {
    const { brand } = usePage<SharedProps>().props;

    return (
        <Link href={route('home')} className="flex items-center gap-2 font-bold tracking-tight" aria-label={`${brand.name} home`}>
            <span className="grid size-8 place-items-center rounded-lg bg-primary text-primary-foreground">
                <Ticket className="size-4" aria-hidden />
            </span>
            <span className="text-lg">{brand.name}</span>
        </Link>
    );
}

function isCurrent(name: string): boolean {
    return route().current(name);
}

/**
 * Everything the header shows on a computer, for phones: pages, language and theme.
 */
function MobileMenu({ nav }: { nav: { name: string; label: string }[] }) {
    const { t } = useTrans();
    const { url, props } = usePage<SharedProps>();
    const [open, setOpen] = useState(false);
    const close = () => setOpen(false);

    const isOrganizer = props.auth.user?.has_organization ?? false;

    useEffect(() => setOpen(false), [url]);

    return (
        <Dialog open={open} onOpenChange={setOpen}>
            <button type="button" onClick={() => setOpen(true)} className="grid size-9 place-items-center rounded-lg text-muted-foreground hover:bg-muted hover:text-foreground md:hidden" aria-label={t('Open menu')}>
                <Menu className="size-5" />
            </button>
            <DialogContent title={props.brand.name} side="right" className="max-w-72">
                <nav className="flex flex-col gap-1" aria-label={t('Main')}>
                    {[...(isOrganizer ? [] : [{ name: 'tickets.index', label: t('My tickets') }]), ...nav.filter((item) => !(isOrganizer && item.name === 'organizer.dashboard'))].map((item) => (
                        <Link
                            key={item.name}
                            href={route(item.name)}
                            onClick={close}
                            className={cn('rounded-lg px-3 py-2.5 text-sm font-medium text-muted-foreground hover:bg-muted hover:text-foreground', isCurrent(item.name) && 'bg-accent text-accent-foreground')}
                        >
                            {item.label}
                        </Link>
                    ))}
                </nav>
                {isOrganizer ? (
                    <Link href={route('organizer.dashboard')} onClick={close} className={cn(buttonVariants(), 'mt-4')}>
                        {t('Organizer dashboard')}
                    </Link>
                ) : (
                    <Link href={route('organizer.register')} onClick={close} className={cn(buttonVariants(), 'mt-4')}>
                        {t('Start selling')}
                    </Link>
                )}
                <div className="mt-auto flex items-center justify-between gap-2 border-t pt-4">
                    <LocaleSwitcher className="-ml-3" />
                    <ThemeToggle />
                </div>
            </DialogContent>
        </Dialog>
    );
}

/**
 * Keep navigation, language and theme controls consistent across public pages on desktop
 * and mobile.
 */
export default function PublicLayout({ children, hideBottomNav = false }: { children: ReactNode; hideBottomNav?: boolean }) {
    const { t } = useTrans();
    const { auth, brand, footer_pages, show_pricing } = usePage<SharedProps>().props;
    const isOrganizer = auth.user?.has_organization ?? false;
    const sellRoute = isOrganizer ? 'organizer.dashboard' : show_pricing ? 'pricing' : 'organizer.register';

    const nav = [
        { name: 'events.index', label: t('Events') },
        ...(show_pricing ? [{ name: 'pricing', label: t('Pricing') }] : []),
        { name: 'organizer.dashboard', label: t('For organizers') },
    ];

    const bottomNav = [
        { name: 'home', label: t('Home'), icon: Home },
        { name: 'events.index', label: t('Explore'), icon: Compass },
        ...(isOrganizer ? [] : [{ name: 'tickets.index', label: t('Tickets'), icon: Ticket }]),
        { name: sellRoute, label: t('Sell'), icon: User },
    ];

    return (
        <div className="flex min-h-dvh flex-col">
            <ImpersonationBanner />
            <a href="#main" className="sr-only z-50 rounded-lg bg-primary px-4 py-2 text-primary-foreground focus:not-sr-only focus:fixed focus:top-3 focus:left-3">
                {t('Skip to content')}
            </a>

            <header className="sticky top-0 z-40 border-b bg-background/85 backdrop-blur-md">
                <div className="mx-auto flex h-16 max-w-7xl items-center gap-3 px-4 md:gap-6">
                    <Logo />
                    <nav className="hidden items-center gap-1 md:flex" aria-label={t('Main')}>
                        {nav.map((item) => (
                            <Link
                                key={item.name}
                                href={route(item.name)}
                                className={cn(
                                    'rounded-lg px-3 py-2 text-sm font-medium text-muted-foreground hover:bg-muted hover:text-foreground',
                                    isCurrent(item.name) && 'text-foreground',
                                )}
                            >
                                {item.label}
                            </Link>
                        ))}
                    </nav>
                    <div className="ml-auto flex items-center gap-1">
                        <Link href={route('events.index')} className="grid size-9 place-items-center rounded-lg text-muted-foreground hover:bg-muted md:hidden" aria-label={t('Search events')}>
                            <Search className="size-4" />
                        </Link>
                        <LocaleSwitcher className="hidden md:inline-flex" />
                        <ThemeToggle className="hidden md:grid" />
                        {isOrganizer ? (
                            <Link href={route('organizer.dashboard')} className={cn(buttonVariants({ size: 'sm' }), 'hidden md:inline-flex')}>
                                {t('Organizer dashboard')}
                            </Link>
                        ) : (
                            <>
                                <Link href={route('tickets.index')} className={cn(buttonVariants({ variant: 'ghost', size: 'sm' }), 'hidden md:inline-flex')}>
                                    <Ticket /> {t('My tickets')}
                                </Link>
                                <Link href={route('organizer.register')} className={cn(buttonVariants({ size: 'sm' }), 'hidden md:inline-flex')}>
                                    {t('Start selling')}
                                </Link>
                            </>
                        )}
                        <UserMenu />
                        <MobileMenu nav={nav} />
                    </div>
                </div>
            </header>

            <main id="main" className={cn('flex-1', !hideBottomNav && 'pb-20 md:pb-0')}>
                {children}
            </main>

            <footer className={cn('border-t bg-muted/30', !hideBottomNav && 'pb-20 md:pb-0')}>
                <div className="mx-auto grid max-w-7xl gap-8 px-4 py-12 sm:grid-cols-2 lg:grid-cols-4">
                    <div className="space-y-3">
                        <Logo />
                        <p className="text-sm text-muted-foreground">{brand.tagline}</p>
                    </div>
                    <div>
                        <h2 className="text-sm font-semibold">{t('Fans')}</h2>
                        <ul className="mt-3 space-y-2 text-sm text-muted-foreground">
                            <li><Link href={route('events.index')} className="hover:text-foreground">{t('Browse events')}</Link></li>
                            {!isOrganizer && <li><Link href={route('tickets.index')} className="hover:text-foreground">{t('My tickets')}</Link></li>}
                        </ul>
                    </div>
                    <div>
                        <h2 className="text-sm font-semibold">{t('Organizers')}</h2>
                        <ul className="mt-3 space-y-2 text-sm text-muted-foreground">
                            {show_pricing && (
                                <li><Link href={route('pricing')} className="hover:text-foreground">{t('Pricing & fee calculator')}</Link></li>
                            )}
                            <li><Link href={route('organizer.dashboard')} className="hover:text-foreground">{t('Organizer dashboard')}</Link></li>
                        </ul>
                    </div>
                    <div>
                        <h2 className="text-sm font-semibold">{t('Support')}</h2>
                        <ul className="mt-3 space-y-2 text-sm text-muted-foreground">
                            <li><a href={`mailto:${brand.support_email}`} className="hover:text-foreground">{brand.support_email}</a></li>
                            <li><a href={`tel:${brand.support_phone}`} className="hover:text-foreground">{brand.support_phone}</a></li>
                            {footer_pages.map((page) => (
                                <li key={page.slug}><Link href={route('pages.show', page.slug)} className="hover:text-foreground">{page.title}</Link></li>
                            ))}
                        </ul>
                    </div>
                </div>
                <p className="mx-auto max-w-7xl px-4 pb-8 text-xs text-muted-foreground">
                    {t('Pay with')} bKash · Nagad · Rocket · Visa · Mastercard · Amex
                </p>
            </footer>

            {!hideBottomNav && (
                <nav className="fixed inset-x-0 bottom-0 z-40 border-t bg-background/95 pb-[env(safe-area-inset-bottom)] backdrop-blur-md md:hidden" aria-label={t('Mobile')}>
                    <ul className={cn('grid', isOrganizer ? 'grid-cols-3' : 'grid-cols-4')}>
                        {bottomNav.map(({ name, label, icon: Icon }) => (
                            <li key={name}>
                                <Link
                                    href={route(name)}
                                    className={cn('flex h-16 flex-col items-center justify-center gap-1 text-[11px] font-medium text-muted-foreground', isCurrent(name) && 'text-primary')}
                                    aria-current={isCurrent(name) ? 'page' : undefined}
                                >
                                    <Icon className="size-5" aria-hidden />
                                    {label}
                                </Link>
                            </li>
                        ))}
                    </ul>
                </nav>
            )}

            <FlashToasts />
            <Toaster position="top-center" richColors />
        </div>
    );
}
