import { Head, Link } from '@inertiajs/react';
import { ArrowRight, BadgeCheck, Calculator, QrCode, ScanLine, ShieldCheck, Wallet, Zap } from 'lucide-react';
import type { ReactNode } from 'react';
import { EventCard } from '@/components/event-card';
import { SearchBar } from '@/components/search-bar';
import { buttonVariants } from '@/components/ui/button';
import { SectionHeading } from '@/components/ui/primitives';
import { CATEGORIES, CITIES, EVENTS } from '@/data/mock';
import { useTrans } from '@/hooks/use-trans';
import PublicLayout from '@/layouts/public-layout';
import { cn } from '@/lib/utils';

function within(days: number) {
    const limit = Date.now() + days * 86_400_000;

    return EVENTS.filter((event) => new Date(event.startsAt).getTime() <= limit);
}

export default function Home() {
    const { t } = useTrans();
    const thisWeek = within(7);
    const trending = EVENTS.filter((event) => event.sellingFast);

    const promises = [
        { icon: Wallet, title: t('Every fee shown upfront'), body: t('The price you see is the price you pay. No surprises at checkout.') },
        { icon: QrCode, title: t('QR code and barcode'), body: t('Tickets by email, SMS and phone wallet, scannable by any device.') },
        { icon: ShieldCheck, title: t('Fair access'), body: t('Purchase limits and verified phones keep scalpers out.') },
    ];

    return (
        <>
            <Head title={t('Event tickets in Bangladesh')} />

            <section className="relative overflow-hidden border-b">
                <div className="absolute inset-0 -z-10 bg-[radial-gradient(60%_80%_at_80%_0%,var(--accent),transparent_70%)]" aria-hidden />
                <div className="mx-auto max-w-7xl px-4 pt-10 pb-12 sm:pt-20 sm:pb-16">
                    <h1 className="max-w-3xl text-4xl font-bold tracking-tight text-balance sm:text-6xl">{t("What's on in Bangladesh")}</h1>
                    <p className="mt-4 max-w-xl text-lg text-muted-foreground">{t('Concerts, comedy, festivals and more. Pay with bKash or card, get your ticket in seconds.')}</p>
                    <SearchBar size="lg" className="mt-8 max-w-3xl" />
                    <div className="mt-5 flex gap-2 overflow-x-auto pb-1 [scrollbar-width:none]" aria-label={t('Popular cities')}>
                        {CITIES.map((city) => (
                            <Link
                                key={city}
                                href={route('events.index', { city })}
                                className="shrink-0 rounded-full border bg-background px-4 py-1.5 text-sm font-medium hover:border-primary hover:text-primary"
                            >
                                {t(city)}
                            </Link>
                        ))}
                    </div>
                </div>
            </section>

            <div className="mx-auto max-w-7xl space-y-14 px-4 py-12">
                <section>
                    <SectionHeading
                        title={t('This week')}
                        action={
                            <Link href={route('events.index', { when: 'week' })} className="flex items-center gap-1 text-sm font-semibold text-primary hover:underline">
                                {t('See all')} <ArrowRight className="size-4" aria-hidden />
                            </Link>
                        }
                    />
                    <div className="-mx-4 flex snap-x snap-mandatory gap-4 overflow-x-auto px-4 pb-2 [scrollbar-width:none] sm:mx-0 sm:grid sm:grid-cols-2 sm:overflow-visible sm:px-0 lg:grid-cols-4">
                        {thisWeek.map((event, index) => (
                            <div key={event.id} className="w-72 shrink-0 snap-start sm:w-auto">
                                <EventCard event={event} priority={index < 2} />
                            </div>
                        ))}
                    </div>
                </section>

                <section>
                    <SectionHeading title={t('Browse by category')} />
                    <ul className="grid grid-cols-2 gap-3 sm:grid-cols-4">
                        {CATEGORIES.map((category) => (
                            <li key={category.id}>
                                <Link
                                    href={route('events.index', { category: category.id })}
                                    className="flex h-20 items-end rounded-2xl p-4 font-semibold text-white transition-transform hover:-translate-y-0.5"
                                    style={{ background: `linear-gradient(135deg, oklch(0.62 0.17 ${category.hue}), oklch(0.4 0.15 ${(category.hue + 40) % 360}))` }}
                                >
                                    {t(category.label)}
                                </Link>
                            </li>
                        ))}
                    </ul>
                </section>

                <section>
                    <SectionHeading title={t('Trending now')} />
                    <div className="grid gap-4 sm:grid-cols-2 lg:grid-cols-4">
                        {trending.map((event) => (
                            <EventCard key={event.id} event={event} />
                        ))}
                    </div>
                </section>

                <section aria-label={t('Why buy here')}>
                    <ul className="grid gap-4 sm:grid-cols-3">
                        {promises.map(({ icon: Icon, title, body }) => (
                            <li key={title} className="rounded-2xl border bg-card p-6">
                                <Icon className="size-6 text-primary" aria-hidden />
                                <h3 className="mt-4 font-semibold">{title}</h3>
                                <p className="mt-1 text-sm text-muted-foreground">{body}</p>
                            </li>
                        ))}
                    </ul>
                </section>

                <section className="overflow-hidden rounded-3xl bg-foreground text-background">
                    <div className="grid gap-10 p-8 sm:p-12 lg:grid-cols-2 lg:items-center">
                        <div>
                            <p className="text-sm font-semibold tracking-wider text-primary uppercase">{t('For organizers')}</p>
                            <h2 className="mt-3 text-3xl font-bold tracking-tight text-balance sm:text-4xl">{t('Know your payout before you sell a single ticket.')}</h2>
                            <p className="mt-4 text-background/70">{t('Publish in minutes, see every fee upfront, scan entries offline and get paid fast.')}</p>
                            <div className="mt-8 flex flex-wrap gap-3">
                                <Link href={route('pricing')} className={cn(buttonVariants({ size: 'lg' }))}>
                                    <Calculator /> {t('Calculate my payout')}
                                </Link>
                                <Link href={route('organizer.dashboard')} className={cn(buttonVariants({ size: 'lg', variant: 'ghost' }), 'text-background hover:bg-background/10 hover:text-background')}>
                                    {t('See the dashboard')}
                                </Link>
                            </div>
                        </div>
                        <ul className="grid gap-3 sm:grid-cols-2">
                            {[
                                { icon: Zap, label: t('Live in 10 minutes') },
                                { icon: BadgeCheck, label: t('Public, fair pricing') },
                                { icon: ScanLine, label: t('Offline gate scanning') },
                                { icon: Wallet, label: t('Payouts in days, not weeks') },
                            ].map(({ icon: Icon, label }) => (
                                <li key={label} className="flex items-center gap-3 rounded-2xl bg-background/5 p-4 ring-1 ring-background/10">
                                    <Icon className="size-5 text-primary" aria-hidden />
                                    <span className="font-medium">{label}</span>
                                </li>
                            ))}
                        </ul>
                    </div>
                </section>
            </div>
        </>
    );
}

Home.layout = (page: ReactNode) => <PublicLayout>{page}</PublicLayout>;
