import { Head, Link } from '@inertiajs/react';
import { Download, Send, Ticket, WifiOff } from 'lucide-react';
import { useState, type ReactNode } from 'react';
import { TicketPass, type TicketPassData } from '@/components/ticket-pass';
import { Button } from '@/components/ui/button';
import { Tabs, TabsContent, TabsList, TabsTrigger } from '@/components/ui/overlay';
import { EmptyState } from '@/components/ui/primitives';
import { EVENTS } from '@/data/mock';
import { useTrans } from '@/hooks/use-trans';
import PublicLayout from '@/layouts/public-layout';
import { cn } from '@/lib/utils';

const TICKETS: TicketPassData[] = [
    {
        code: 'T1.01JF8Z3K9Q4M2X7N5B6V8C0D1E.a9f3c2e1',
        shortCode: '482910375516',
        eventTitle: EVENTS[0].title,
        startsAt: EVENTS[0].startsAt,
        venue: `${EVENTS[0].venue}, ${EVENTS[0].city}`,
        ticketType: 'VIP',
        holder: 'Nusrat Jahan',
        gate: 'Gate 2',
    },
    {
        code: 'T1.01JF8Z4P2R7T9W3Y5A6S8D0F2G.7c1b9e04',
        shortCode: '913377204861',
        eventTitle: EVENTS[1].title,
        startsAt: EVENTS[1].startsAt,
        venue: `${EVENTS[1].venue}, ${EVENTS[1].city}`,
        ticketType: 'Gold',
        holder: 'Nusrat Jahan',
        seat: 'E12',
    },
];

export default function TicketsIndex() {
    const { t } = useTrans();
    const [active, setActive] = useState(0);
    const ticket = TICKETS[active];

    return (
        <>
            <Head title={t('My tickets')} />

            <div className="mx-auto max-w-5xl px-4 py-8">
                <h1 className="text-2xl font-bold tracking-tight">{t('My tickets')}</h1>
                <p className="mt-1 flex items-center gap-1.5 text-sm text-muted-foreground">
                    <WifiOff className="size-4" aria-hidden /> {t('Your tickets are saved on this phone and work without internet.')}
                </p>

                <Tabs defaultValue="upcoming" className="mt-6">
                    <TabsList>
                        <TabsTrigger value="upcoming">{t('Upcoming')}</TabsTrigger>
                        <TabsTrigger value="past">{t('Past')}</TabsTrigger>
                    </TabsList>

                    <TabsContent value="upcoming" className="mt-6">
                        <div className="grid gap-8 lg:grid-cols-[18rem_1fr]">
                            <ul className="-mx-4 flex gap-3 overflow-x-auto px-4 pb-1 [scrollbar-width:none] lg:mx-0 lg:flex-col lg:px-0">
                                {TICKETS.map((item, index) => (
                                    <li key={item.code} className="w-64 shrink-0 lg:w-auto">
                                        <button
                                            type="button"
                                            onClick={() => setActive(index)}
                                            className={cn('w-full rounded-xl border p-4 text-left transition-colors', index === active ? 'border-primary bg-accent/50' : 'hover:bg-muted/50')}
                                            aria-pressed={index === active}
                                        >
                                            <p className="line-clamp-1 font-semibold">{item.eventTitle}</p>
                                            <p className="text-sm text-muted-foreground">
                                                {item.ticketType} · {item.seat ? `${t('Seat')} ${item.seat}` : item.gate}
                                            </p>
                                        </button>
                                    </li>
                                ))}
                            </ul>

                            <div>
                                <TicketPass ticket={ticket} />
                                <div className="mx-auto mt-4 grid max-w-sm grid-cols-3 gap-2">
                                    <Button variant="outline" size="sm" className="h-auto flex-col gap-1 py-3 text-xs">
                                        <Ticket /> {t('Add to wallet')}
                                    </Button>
                                    <Button variant="outline" size="sm" className="h-auto flex-col gap-1 py-3 text-xs">
                                        <Download /> {t('PDF')}
                                    </Button>
                                    <Button variant="outline" size="sm" className="h-auto flex-col gap-1 py-3 text-xs">
                                        <Send /> {t('Transfer')}
                                    </Button>
                                </div>
                            </div>
                        </div>
                    </TabsContent>

                    <TabsContent value="past" className="mt-6">
                        <EmptyState
                            icon={<Ticket />}
                            title={t('No past events yet')}
                            body={t('Events you attend will show up here.')}
                            action={
                                <Link href={route('events.index')} className="font-semibold text-primary hover:underline">
                                    {t('Browse events')}
                                </Link>
                            }
                        />
                    </TabsContent>
                </Tabs>
            </div>
        </>
    );
}

TicketsIndex.layout = (page: ReactNode) => <PublicLayout>{page}</PublicLayout>;
