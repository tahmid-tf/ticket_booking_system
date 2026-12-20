import { Head, Link } from '@inertiajs/react';
import { ShieldCheck, UserRound } from 'lucide-react';
import type { ReactNode } from 'react';
import { useTrans } from '@/hooks/use-trans';
import PublicLayout from '@/layouts/public-layout';
import { cn } from '@/lib/utils';

/**
 * Keep profile and security settings under the public site header with a shared account
 * menu.
 */
export default function SettingsLayout({ title, children }: { title: string; children: ReactNode }) {
    const { t } = useTrans();

    const items = [
        { name: 'settings.profile', label: t('Profile'), icon: UserRound },
        { name: 'settings.security', label: t('Security'), icon: ShieldCheck },
    ];

    return (
        <PublicLayout>
            <Head title={title} />
            <div className="mx-auto max-w-5xl px-4 py-8 sm:py-12">
                <h1 className="text-2xl font-bold tracking-tight sm:text-3xl">{t('Settings')}</h1>
                <div className="mt-6 grid gap-8 md:grid-cols-[12rem_1fr]">
                    <nav className="flex gap-1 overflow-x-auto md:flex-col" aria-label={t('Settings')}>
                        {items.map(({ name, label, icon: Icon }) => (
                            <Link
                                key={name}
                                href={route(name)}
                                className={cn(
                                    'flex shrink-0 items-center gap-2.5 rounded-lg px-3 py-2.5 text-sm font-medium text-muted-foreground hover:bg-muted hover:text-foreground',
                                    route().current(name) && 'bg-accent text-accent-foreground',
                                )}
                                aria-current={route().current(name) ? 'page' : undefined}
                            >
                                <Icon className="size-4" aria-hidden /> {label}
                            </Link>
                        ))}
                    </nav>
                    <div className="grid min-w-0 gap-6">{children}</div>
                </div>
            </div>
        </PublicLayout>
    );
}
