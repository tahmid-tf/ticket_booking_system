import { Head, Link } from '@inertiajs/react';
import { CalendarPlus, CheckCircle2, Mail, MessageSquare, Ticket } from 'lucide-react';
import { motion } from 'motion/react';
import type { ReactNode } from 'react';
import { buttonVariants } from '@/components/ui/button';
import { Card } from '@/components/ui/primitives';
import { findEvent } from '@/data/mock';
import { useTrans } from '@/hooks/use-trans';
import PublicLayout from '@/layouts/public-layout';
import { formatEventDate, formatTime } from '@/lib/dates';
import { cn } from '@/lib/utils';

export default function CheckoutSuccess({ slug }: { slug: string }) {
    const { t, locale } = useTrans();
    const event = findEvent(slug);

    return (
        <>
            <Head title={t("You're going!")} />

            <div className="mx-auto max-w-lg px-4 py-14 text-center">
                <motion.div initial={{ scale: 0.6, opacity: 0 }} animate={{ scale: 1, opacity: 1 }} transition={{ type: 'spring', stiffness: 260, damping: 18 }}>
                    <CheckCircle2 className="mx-auto size-16 text-success" aria-hidden />
                </motion.div>
                <h1 className="mt-6 text-3xl font-bold tracking-tight">{t("You're going!")}</h1>
                <p className="mt-2 text-muted-foreground">
                    {event.title} · {formatEventDate(event.startsAt, locale)}, {formatTime(event.startsAt, locale)}
                </p>

                <Card className="mt-8 divide-y text-left">
                    {[
                        { icon: MessageSquare, label: t('SMS with your ticket link sent') },
                        { icon: Mail, label: t('PDF tickets and receipt emailed') },
                        { icon: Ticket, label: t('Saved in My tickets, available offline') },
                    ].map(({ icon: Icon, label }) => (
                        <p key={label} className="flex items-center gap-3 p-4 text-sm">
                            <Icon className="size-5 text-primary" aria-hidden /> {label}
                        </p>
                    ))}
                </Card>

                <div className="mt-8 flex flex-col gap-3 sm:flex-row sm:justify-center">
                    <Link href={route('tickets.index')} className={cn(buttonVariants({ size: 'lg' }))}>
                        <Ticket /> {t('View my tickets')}
                    </Link>
                    <button type="button" className={cn(buttonVariants({ size: 'lg', variant: 'outline' }))}>
                        <CalendarPlus /> {t('Add to calendar')}
                    </button>
                </div>
            </div>
        </>
    );
}

CheckoutSuccess.layout = (page: ReactNode) => <PublicLayout>{page}</PublicLayout>;
