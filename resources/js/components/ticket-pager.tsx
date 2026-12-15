import { CheckCircle2, ChevronLeft, ChevronRight } from 'lucide-react';
import { useEffect, useRef, useState, type ReactNode } from 'react';
import { TicketPass, type TicketPassData } from '@/components/ticket-pass';
import { Button } from '@/components/ui/button';
import { useTrans } from '@/hooks/use-trans';
import { cn } from '@/lib/utils';

/** How far a finger has to slide sideways before it counts as a swipe. */
const SWIPE_PX = 50;

/**
 * One ticket at a time with a strip of ticket numbers, arrows and swipe,
 * so a buyer with many tickets never has to scroll through all of them.
 */
export function TicketPager({ tickets, renderBelow }: { tickets: TicketPassData[]; renderBelow?: (ticket: TicketPassData) => ReactNode }) {
    const { t } = useTrans();
    const [index, setIndex] = useState(0);
    const touchStart = useRef<number | null>(null);
    const strip = useRef<HTMLDivElement>(null);
    const current = Math.min(index, tickets.length - 1);
    const ticket = tickets[current];
    const checkedIn = tickets.filter((item) => item.status === 'used').length;

    const ticketKey = tickets.map((item) => item.ulid).join();

    useEffect(() => {
        setIndex(0);
    }, [ticketKey]);

    useEffect(() => {
        strip.current?.querySelector<HTMLElement>('[aria-current="true"]')?.scrollIntoView({ block: 'nearest', inline: 'center', behavior: 'smooth' });
    }, [current]);

    if (!ticket) {
        return null;
    }

    if (tickets.length === 1) {
        return (
            <>
                <TicketPass ticket={ticket} />
                {renderBelow?.(ticket)}
            </>
        );
    }

    const go = (next: number) => setIndex(Math.max(0, Math.min(tickets.length - 1, next)));

    return (
        <div className="mx-auto grid w-full max-w-sm gap-4">
            <div className="flex items-center justify-between gap-2">
                <Button variant="outline" size="icon" className="size-10 shrink-0 rounded-full" onClick={() => go(current - 1)} disabled={current === 0} aria-label={t('Previous ticket')}>
                    <ChevronLeft />
                </Button>
                <div className="text-center" aria-live="polite">
                    <p className="font-semibold">{t('Ticket :current of :total', { current: current + 1, total: tickets.length })}</p>
                    <p className="text-xs text-muted-foreground">{t(':count of :total checked in', { count: checkedIn, total: tickets.length })}</p>
                </div>
                <Button variant="outline" size="icon" className="size-10 shrink-0 rounded-full" onClick={() => go(current + 1)} disabled={current === tickets.length - 1} aria-label={t('Next ticket')}>
                    <ChevronRight />
                </Button>
            </div>

            <div ref={strip} className="-mx-4 flex gap-2 overflow-x-auto px-4 pb-1 [scrollbar-width:none]" role="tablist" aria-label={t('Your tickets')}>
                {tickets.map((item, position) => (
                    <button
                        key={item.ulid}
                        type="button"
                        role="tab"
                        aria-selected={position === current}
                        aria-current={position === current}
                        onClick={() => go(position)}
                        className={cn(
                            'flex shrink-0 items-center gap-1.5 rounded-full border px-3 py-1.5 font-mono text-xs font-semibold transition-colors',
                            position === current ? 'border-primary bg-primary text-primary-foreground' : 'bg-card hover:bg-muted',
                        )}
                    >
                        {item.status === 'used' && <CheckCircle2 className={cn('size-3.5', position === current ? '' : 'text-success')} aria-label={t('Checked in')} />}
                        {item.number}
                    </button>
                ))}
            </div>

            <div
                onTouchStart={(event) => (touchStart.current = event.touches[0].clientX)}
                onTouchEnd={(event) => {
                    if (touchStart.current === null) {
                        return;
                    }

                    const moved = event.changedTouches[0].clientX - touchStart.current;
                    touchStart.current = null;

                    if (Math.abs(moved) > SWIPE_PX) {
                        go(moved < 0 ? current + 1 : current - 1);
                    }
                }}
            >
                <TicketPass key={ticket.ulid} ticket={ticket} />
            </div>
            <p className="-mt-2 text-center text-xs text-muted-foreground">{t('Swipe or use the arrows to see your other tickets.')}</p>
            {renderBelow?.(ticket)}
        </div>
    );
}
