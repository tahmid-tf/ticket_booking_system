import { Link, usePage } from '@inertiajs/react';
import { BarChart3, CalendarDays, Menu, Plus, ScanLine, Settings, Ticket, Users, Wallet } from 'lucide-react';
import { useState, type ReactNode } from 'react';
import { Toaster } from 'sonner';
import { LocaleSwitcher } from '@/components/locale-switcher';
import { ThemeToggle } from '@/components/theme-toggle';
import { buttonVariants } from '@/components/ui/button';
import { Dialog, DialogContent } from '@/components/ui/overlay';
import { useTrans } from '@/hooks/use-trans';
import { cn } from '@/lib/utils';
import type { SharedProps } from '@/types';

function SidebarNav() {
    const { t } = useTrans();

    const items = [
        { href: route('organizer.dashboard'), label: t('Overview'), icon: BarChart3, current: true },
        { href: '#', label: t('Events'), icon: CalendarDays },
        { href: '#', label: t('Orders'), icon: Ticket },
        { href: '#', label: t('Attendees'), icon: Users },
        { href: '#', label: t('Check-in'), icon: ScanLine },
        { href: '#', label: t('Payouts'), icon: Wallet },
        { href: '#', label: t('Settings'), icon: Settings },
    ];

    return (
        <nav className="flex flex-col gap-1" aria-label={t('Organizer')}>
            {items.map(({ href, label, icon: Icon, current }) => (
                <Link
                    key={label}
                    href={href}
                    className={cn(
                        'flex items-center gap-3 rounded-lg px-3 py-2.5 text-sm font-medium text-muted-foreground hover:bg-muted hover:text-foreground',
                        current && 'bg-accent text-accent-foreground',
                    )}
                    aria-current={current ? 'page' : undefined}
                >
                    <Icon className="size-4" aria-hidden />
                    {label}
                </Link>
            ))}
        </nav>
    );
}

export default function OrganizerLayout({ children, title }: { children: ReactNode; title: string }) {
    const { t } = useTrans();
    const { brand } = usePage<SharedProps>().props;
    const [open, setOpen] = useState(false);

    return (
        <div className="min-h-dvh lg:grid lg:grid-cols-[16rem_1fr]">
            <aside className="sticky top-0 hidden h-dvh flex-col gap-6 border-r bg-muted/30 p-4 lg:flex">
                <Link href={route('home')} className="flex items-center gap-2 px-2 pt-1 font-bold tracking-tight">
                    <span className="grid size-8 place-items-center rounded-lg bg-primary text-primary-foreground">
                        <Ticket className="size-4" aria-hidden />
                    </span>
                    {brand.name}
                </Link>
                <SidebarNav />
                <div className="mt-auto rounded-xl border bg-card p-4 text-sm">
                    <p className="font-semibold">{t('Starter plan')}</p>
                    <p className="mt-1 text-muted-foreground">{t('Upgrade for seat maps and faster payouts.')}</p>
                    <Link href={route('pricing')} className="mt-3 inline-block font-semibold text-primary hover:underline">
                        {t('Compare plans')}
                    </Link>
                </div>
            </aside>

            <div className="flex min-w-0 flex-col">
                <header className="sticky top-0 z-30 flex h-16 items-center gap-3 border-b bg-background/85 px-4 backdrop-blur-md sm:px-6">
                    <Dialog open={open} onOpenChange={setOpen}>
                        <button type="button" onClick={() => setOpen(true)} className="grid size-9 place-items-center rounded-lg hover:bg-muted lg:hidden" aria-label={t('Open menu')}>
                            <Menu className="size-5" />
                        </button>
                        <DialogContent title={brand.name} side="right" className="max-w-72">
                            <SidebarNav />
                        </DialogContent>
                    </Dialog>
                    <h1 className="truncate text-lg font-semibold">{t(title)}</h1>
                    <div className="ml-auto flex items-center gap-1">
                        <LocaleSwitcher className="hidden sm:inline-flex" />
                        <ThemeToggle />
                        <Link href="#" className={cn(buttonVariants({ size: 'sm' }))}>
                            <Plus /> <span className="hidden sm:inline">{t('Create event')}</span>
                        </Link>
                    </div>
                </header>
                <main className="flex-1 p-4 sm:p-6">{children}</main>
            </div>
            <Toaster position="top-center" richColors />
        </div>
    );
}
