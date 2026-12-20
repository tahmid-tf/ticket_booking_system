import { Link, usePage } from '@inertiajs/react';
import { BarChart3, CalendarDays, Clock, CreditCard, History, Inbox, Menu, Plus, ScanLine, ScrollText, Settings, ShieldAlert, ShieldCheck, Store, Ticket, Trash2, UserCheck, Users, Wallet } from 'lucide-react';
import { useEffect, useState, type ReactNode } from 'react';
import { Toaster } from 'sonner';
import { FlashToasts } from '@/components/flash-toasts';
import { LocaleSwitcher } from '@/components/locale-switcher';
import { ThemeToggle } from '@/components/theme-toggle';
import { buttonVariants } from '@/components/ui/button';
import { Dialog, DialogContent } from '@/components/ui/overlay';
import { UserMenu } from '@/components/user-menu';
import { AdminModeBanner } from '@/components/admin-mode-banner';
import { ImpersonationBanner } from '@/components/impersonation-banner';
import { useTrans } from '@/hooks/use-trans';
import { cn } from '@/lib/utils';
import type { SharedProps } from '@/types';

function SidebarNav() {
    const { t } = useTrans();
    const { organization } = usePage<SharedProps>().props;
    const canBill = organization?.role === 'owner' || organization?.role === 'finance';
    const canSeeSales = organization?.role !== 'scanner';

    const items = organization?.role === 'scanner' ? [
        { route: 'organizer.scanner-dashboard', label: t('Dashboard'), icon: BarChart3 },
        { route: 'organizer.check-in.index', match: 'organizer.check-in.*', label: t('Scan tickets'), icon: ScanLine },
        { route: 'organizer.scans.index', match: 'organizer.scans.*', label: t('Check-in history'), icon: History },
        { route: 'settings.profile', label: t('Settings'), icon: Settings },
    ] : [
        { route: 'organizer.dashboard', label: t('Overview'), icon: BarChart3 },
        { route: 'organizer.events.index', match: 'organizer.events.*', label: t('Events'), icon: CalendarDays },
        ...(canSeeSales
            ? [
                  { route: 'organizer.orders.index', match: 'organizer.orders.*', label: t('Orders'), icon: Ticket },
                  { route: 'organizer.attendees.index', match: 'organizer.attendees.*', label: t('Attendees'), icon: Users },
                  ...(organization?.role === 'owner' || organization?.role === 'manager'
                      ? [{ route: 'organizer.deletion-requests.index', label: t('Deletion requests'), icon: Inbox, count: organization.pending_deletion_requests }]
                      : []),
                  { route: 'organizer.deleted-tickets.index', label: t('Deleted tickets'), icon: Trash2 },
              ]
            : []),
        { route: 'organizer.check-in.index', match: 'organizer.check-in.*', label: t('Check-in'), icon: ScanLine },
        { route: 'organizer.scans.index', match: 'organizer.scans.*', label: t('Check-in history'), icon: History },
        ...(organization?.role === 'owner' || organization?.role === 'manager'
            ? [{ route: 'organizer.scanner-assignments.index', label: t('Scanner assignments'), icon: UserCheck }]
            : []),
        ...(canBill && organization?.features.payouts ? [{ route: 'organizer.payouts.index', match: 'organizer.payouts.*', label: t('Payouts'), icon: Wallet }] : []),
        ...(organization?.role === 'owner'
            ? [
                  { route: 'organizer.team', label: t('Staff accounts'), icon: Users },
                  { route: 'organizer.manager-access.index', label: t('Manager access'), icon: ShieldCheck },
                  { route: 'organizer.audit-log', label: t('Audit log'), icon: ScrollText },
              ]
            : []),
        ...(canBill && organization?.features.billing ? [{ route: 'organizer.billing', label: t('Billing'), icon: CreditCard }] : []),
        ...(organization?.role === 'owner' || organization?.role === 'manager'
            ? [{ route: 'organizer.details', label: t('Organizer details'), icon: Store }]
            : []),
        { route: 'settings.profile', label: t('Settings'), icon: Settings },
    ];

    return (
        <nav className="flex flex-col gap-1" aria-label={t('Organizer')}>
            {items.map(({ route: name, label, icon: Icon, ...item }) => {
                const count = 'count' in item ? Number(item.count) : 0;
                const current = name !== null && route().current(('match' in item && item.match) || name + '*');
                const classes = cn(
                    'flex items-center gap-3 rounded-lg px-3 py-2.5 text-sm font-medium text-muted-foreground',
                    name ? 'hover:bg-muted hover:text-foreground' : 'cursor-default opacity-60',
                    current && 'bg-accent text-accent-foreground',
                );

                return name ? (
                    <Link key={label} href={route(name)} className={classes} aria-current={current ? 'page' : undefined}>
                        <Icon className="size-4" aria-hidden />
                        {label}
                        {count > 0 && (
                            <span className="ml-auto rounded-full bg-primary px-2 py-0.5 text-xs font-semibold text-primary-foreground" aria-label={t(':count waiting', { count })}>
                                {count}
                            </span>
                        )}
                    </Link>
                ) : (
                    <span key={label} className={classes} aria-disabled="true">
                        <Icon className="size-4" aria-hidden />
                        {label}
                        <span className="ml-auto rounded bg-muted px-1.5 py-0.5 text-[10px] uppercase">{t('Soon')}</span>
                    </span>
                );
            })}
        </nav>
    );
}

function VerificationBanner() {
    const { t } = useTrans();
    const { organization } = usePage<SharedProps>().props;

    if (!organization || organization.kyc_status === 'verified') {
        return null;
    }

    const rejected = organization.kyc_status === 'rejected';
    const payouts = organization.features.payouts;
    const rejectedText = payouts ? t('We could not verify your documents. Fix them to unlock payouts.') : t('We could not verify your documents. Please fix them.');
    const reviewText = payouts
        ? t('We are reviewing your documents. You can create events now; payouts start once you are verified.')
        : t('We are reviewing your documents. You can create events now.');

    return (
        <div className={cn('flex flex-wrap items-center gap-3 border-b px-4 py-3 text-sm sm:px-6', rejected ? 'bg-destructive/10' : 'bg-warning/15')} role="status">
            {rejected ? <ShieldAlert className="size-4 shrink-0 text-destructive" aria-hidden /> : <Clock className="size-4 shrink-0" aria-hidden />}
            <p className="flex-1">
                {rejected ? rejectedText : reviewText}
            </p>
            {rejected && (
                <Link href={`${route('organizer.details')}#verification`} className="font-semibold text-destructive hover:underline">
                    {t('Review documents')}
                </Link>
            )}
        </div>
    );
}

/**
 * Build navigation for the current team role. The menu reflects available actions, while
 * the server checks access on each request.
 */
export default function OrganizerLayout({ children, title }: { children: ReactNode; title: string }) {
    const { t } = useTrans();
    const { url, props } = usePage<SharedProps>();
    const { brand, organization, auth } = props;
    const [open, setOpen] = useState(false);

    useEffect(() => setOpen(false), [url]);

    return (
        <>
            <ImpersonationBanner />
            <AdminModeBanner />
            <div className="min-h-dvh lg:grid lg:grid-cols-[16rem_1fr]">
                <aside className="sticky top-0 hidden h-dvh flex-col gap-6 border-r bg-muted/30 p-4 lg:flex">
                    <Link href={route('home')} className="flex items-center gap-2 px-2 pt-1 font-bold tracking-tight">
                        <span className="grid size-8 place-items-center rounded-lg bg-primary text-primary-foreground">
                            <Ticket className="size-4" aria-hidden />
                        </span>
                        {brand.name}
                    </Link>
                    {organization && (
                        <div className="flex items-center gap-3 rounded-xl border bg-card p-3">
                            {organization.logo_url ? (
                                <img src={organization.logo_url} alt="" className="size-9 rounded-lg object-cover" />
                            ) : (
                                <span className="grid size-9 place-items-center rounded-lg bg-accent text-sm font-bold text-accent-foreground">{organization.name.charAt(0)}</span>
                            )}
                            <div className="min-w-0">
                                <p className="truncate text-sm font-semibold">{organization.name}</p>
                                {auth.user?.name && !props.adminMode && <p className="text-xs break-words text-muted-foreground">{auth.user.name}</p>}
                                <p className="text-xs text-muted-foreground">{props.adminMode ? t('Platform admin') : organization.role ? t(organization.role.charAt(0).toUpperCase() + organization.role.slice(1)) : ''}</p>
                            </div>
                        </div>
                    )}
                    <SidebarNav />
                    {organization?.features.billing && (
                        <div className="mt-auto rounded-xl border bg-card p-4 text-sm">
                            <p className="font-semibold">{t(':plan plan', { plan: organization.plan ?? 'Starter' })}</p>
                            <p className="mt-1 text-muted-foreground">{t('Upgrade for seat maps and faster payouts.')}</p>
                            <Link
                                href={organization.role === 'owner' || organization.role === 'finance' ? route('organizer.billing') : route('pricing')}
                                className="mt-3 inline-block font-semibold text-primary hover:underline"
                            >
                                {t('Compare plans')}
                            </Link>
                        </div>
                    )}
                </aside>

                <div className="flex min-w-0 flex-col">
                    <header className="sticky top-0 z-30 flex h-16 items-center gap-3 border-b bg-background/85 px-4 backdrop-blur-md sm:px-6">
                        <Dialog open={open} onOpenChange={setOpen}>
                            <button type="button" onClick={() => setOpen(true)} className="grid size-9 place-items-center rounded-lg hover:bg-muted lg:hidden" aria-label={t('Open menu')}>
                                <Menu className="size-5" />
                            </button>
                            <DialogContent title={organization?.name ?? brand.name} side="left" className="max-w-72">
                                <SidebarNav />
                                <div className="mt-auto flex items-center justify-between gap-2 border-t pt-4">
                                    <LocaleSwitcher className="-ml-3" />
                                    <ThemeToggle />
                                </div>
                            </DialogContent>
                        </Dialog>
                        <h1 className="truncate text-lg font-semibold">{t(title)}</h1>
                        <div className="ml-auto flex items-center gap-1">
                            <LocaleSwitcher className="hidden sm:inline-flex" />
                            <ThemeToggle />
                            {organization?.permissions.includes('events') && (
                                <Link href={route('organizer.events.create')} className={buttonVariants({ size: 'sm' })}>
                                    <Plus /> <span className="hidden sm:inline">{t('Create event')}</span>
                                </Link>
                            )}
                            <UserMenu />
                        </div>
                    </header>
                    <VerificationBanner />
                    <main className="flex-1 p-4 sm:p-6">{children}</main>
                </div>
                <FlashToasts />
                <Toaster position="top-center" richColors />
            </div>
        </>
    );
}
