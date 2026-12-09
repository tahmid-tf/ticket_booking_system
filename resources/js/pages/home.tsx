import { Head, usePage } from '@inertiajs/react';
import { QrCode, ScanLine, Wallet } from 'lucide-react';
import { LocaleSwitcher } from '@/components/locale-switcher';
import { Button } from '@/components/ui/button';
import { useTrans } from '@/hooks/use-trans';
import { formatMoney } from '@/lib/money';
import type { SharedProps } from '@/types';

/**
 * Temporary landing page proving the stack works (Inertia, React, Tailwind
 * tokens, i18n, money formatting). Phase 1 replaces it with the real home.
 */
export default function Home() {
    const { brand } = usePage<SharedProps>().props;
    const { t, locale } = useTrans();

    const features = [
        { icon: Wallet, title: t('Every fee shown upfront'), body: t('Organizers see their exact payout before selling a ticket.') },
        { icon: QrCode, title: t('QR code and barcode'), body: t('Tickets by email, SMS and phone wallet.') },
        { icon: ScanLine, title: t('Scan offline'), body: t('Phones or handheld scanners, even without internet.') },
    ];

    return (
        <>
            <Head title={t('Event tickets in Bangladesh')} />

            <header className="mx-auto flex max-w-6xl items-center justify-between px-4 py-4">
                <span className="text-lg font-bold tracking-tight">{brand.name}</span>
                <LocaleSwitcher />
            </header>

            <main className="mx-auto max-w-6xl px-4 pt-12 pb-24 sm:pt-24">
                <h1 className="max-w-3xl text-4xl font-bold tracking-tight text-balance sm:text-6xl">{brand.tagline}</h1>
                <p className="mt-6 max-w-2xl text-lg text-muted-foreground">
                    {t('Tickets from :price. Pay with bKash, cards or international cards.', { price: formatMoney(15000, { locale }) })}
                </p>
                <div className="mt-8 flex flex-wrap gap-3">
                    <Button size="lg">{t('Browse events')}</Button>
                    <Button size="lg" variant="outline">
                        {t('Start selling')}
                    </Button>
                </div>

                <ul className="mt-20 grid gap-4 sm:grid-cols-3">
                    {features.map(({ icon: Icon, title, body }) => (
                        <li key={title} className="rounded-xl border bg-card p-6">
                            <Icon className="size-6 text-primary" aria-hidden />
                            <h2 className="mt-4 font-semibold">{title}</h2>
                            <p className="mt-1 text-sm text-muted-foreground">{body}</p>
                        </li>
                    ))}
                </ul>
            </main>
        </>
    );
}
