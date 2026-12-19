import { Head, Link } from '@inertiajs/react';
import { Download, Wallet } from 'lucide-react';
import type { ReactNode } from 'react';
import { type TicketPassData } from '@/components/ticket-pass';
import { TicketPager } from '@/components/ticket-pager';
import { buttonVariants } from '@/components/ui/button';
import { useTrans } from '@/hooks/use-trans';
import PublicLayout from '@/layouts/public-layout';
import { cn } from '@/lib/utils';

type TicketLinkProps = {
    tickets: TicketPassData[];
    reference: string;
    pdfUrl: string;
};

/**
 * The page behind the link in the ticket SMS and email. No sign-in needed:
 * the link itself is the key.
 */
export default function TicketLink({ tickets, reference, pdfUrl }: TicketLinkProps) {
    const { t } = useTrans();
    const title = tickets.length === 1 ? tickets[0].event_title : t(':count tickets', { count: tickets.length });
    const isCancelled = tickets.every((ticket) => ticket.event_cancelled);

    return (
        <>
            <Head title={title} />

            <div className="mx-auto max-w-md px-4 py-8">
                <h1 className="sr-only">{title}</h1>
                <p className="text-center text-sm text-muted-foreground">{t('Order :reference', { reference })}</p>

                <div className="mt-4">
                    <TicketPager
                        tickets={tickets}
                        renderBelow={(ticket) =>
                            (ticket.links.apple || ticket.links.google) && (
                                <div className="mx-auto mt-3 flex max-w-sm gap-2">
                                    {ticket.links.apple && (
                                        <a href={ticket.links.apple} className={cn(buttonVariants({ variant: 'outline', size: 'sm' }), 'flex-1')}>
                                            <Wallet /> {t('Apple Wallet')}
                                        </a>
                                    )}
                                    {ticket.links.google && (
                                        <a href={ticket.links.google} className={cn(buttonVariants({ variant: 'outline', size: 'sm' }), 'flex-1')}>
                                            <Wallet /> {t('Google Wallet')}
                                        </a>
                                    )}
                                </div>
                            )
                        }
                    />
                </div>

                {!isCancelled && (
                    <a href={pdfUrl} target="_blank" rel="noopener" className={cn(buttonVariants({ size: 'lg' }), 'mt-8 w-full')}>
                        <Download /> {tickets.length === 1 ? t('Download PDF') : t('Download all as PDF')}
                    </a>
                )}
                {tickets.some((ticket) => ticket.can_transfer) && (
                    <p className="mt-4 text-center text-sm text-muted-foreground">
                        {t('Want to transfer a ticket?')}{' '}
                        <Link href={route('tickets.index')} className="font-medium text-primary hover:underline">
                            {t('Open My tickets')}
                        </Link>
                    </p>
                )}
            </div>
        </>
    );
}

TicketLink.layout = (page: ReactNode) => <PublicLayout>{page}</PublicLayout>;
