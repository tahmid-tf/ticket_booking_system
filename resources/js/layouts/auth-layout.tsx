import { Head } from '@inertiajs/react';
import type { ReactNode } from 'react';
import { Toaster } from 'sonner';
import { FlashToasts } from '@/components/flash-toasts';
import { LocaleSwitcher } from '@/components/locale-switcher';
import { ThemeToggle } from '@/components/theme-toggle';
import { Logo } from '@/layouts/public-layout';
import { cn } from '@/lib/utils';

/**
 * Share the page frame across sign-in, registration and verification. Use the wider form
 * area when collecting organizer details.
 */
export default function AuthLayout({ title, description, children, footer, wide = false }: { title: string; description?: string; children: ReactNode; footer?: ReactNode; wide?: boolean }) {
    return (
        <div className="flex min-h-dvh flex-col bg-muted/30">
            <Head title={title} />
            <header className="flex h-16 items-center justify-between px-4 sm:px-6">
                <Logo />
                <div className="flex items-center gap-1">
                    <LocaleSwitcher />
                    <ThemeToggle />
                </div>
            </header>
            <main className="flex flex-1 items-start justify-center px-4 pt-6 pb-16 sm:items-center">
                <div className={cn('w-full', wide ? 'max-w-2xl' : 'max-w-md')}>
                    <div className="rounded-2xl border bg-card p-6 shadow-sm sm:p-8">
                        <h1 className="text-2xl font-bold tracking-tight">{title}</h1>
                        {description && <p className="mt-2 text-sm text-muted-foreground">{description}</p>}
                        <div className="mt-6">{children}</div>
                    </div>
                    {footer && <div className="mt-6 text-center text-sm text-muted-foreground">{footer}</div>}
                </div>
            </main>
            <FlashToasts />
            <Toaster position="top-center" richColors />
        </div>
    );
}
