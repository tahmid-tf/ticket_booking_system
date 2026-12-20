import { Head, Link, router, useForm } from '@inertiajs/react';
import { Download, Phone, RotateCcw, Send, Smartphone, Ticket, Wallet } from 'lucide-react';
import { useMemo, useState, type FormEvent, type ReactNode } from 'react';
import { type TicketPassData } from '@/components/ticket-pass';
import { TicketPager } from '@/components/ticket-pager';
import { Button, buttonVariants } from '@/components/ui/button';
import { Field, Input } from '@/components/ui/input';
import { Dialog, DialogContent, Tabs, TabsContent, TabsList, TabsTrigger } from '@/components/ui/overlay';
import { Badge, Card, EmptyState } from '@/components/ui/primitives';
import { useTrans } from '@/hooks/use-trans';
import PublicLayout from '@/layouts/public-layout';
import { formatEventDate } from '@/lib/dates';
import { cn } from '@/lib/utils';

type TicketsProps = {
    tickets: TicketPassData[];
    phones: string[];
    lookupPhone: string | null;
};

function PhoneInput({ id, value, onChange }: { id: string; value: string; onChange: (value: string) => void }) {
    return (
        <div className="flex">
            <span className="inline-flex items-center rounded-l-lg border border-r-0 bg-muted px-3 text-sm text-muted-foreground">+880</span>
            <Input
                id={id}
                required
                type="tel"
                inputMode="numeric"
                autoComplete="tel-national"
                placeholder="17XXXXXXXX"
                className="rounded-l-none"
                value={value}
                onChange={(e) => onChange(e.target.value)}
            />
        </div>
    );
}

/** Prove a phone number by OTP to see the tickets held by it. */
function FindByPhone({ lookupPhone, compact = false }: { lookupPhone: string | null; compact?: boolean }) {
    const { t } = useTrans();
    const phoneForm = useForm({ phone: '' });
    const codeForm = useForm({ code: '' });

    const sendCode = (e: FormEvent) => {
        e.preventDefault();
        phoneForm.post(route('tickets.find.send'), { preserveScroll: true });
    };

    const verify = (e: FormEvent) => {
        e.preventDefault();
        codeForm.post(route('tickets.find.verify'), { preserveScroll: true, onSuccess: () => codeForm.reset() });
    };

    return (
        <Card className={cn('p-5', !compact && 'mx-auto max-w-md p-6')}>
            <h2 className="flex items-center gap-2 font-semibold">
                <Phone className="size-4" aria-hidden /> {compact ? t('Tickets on another number?') : t('Find your tickets')}
            </h2>
            <p className="mt-1 text-sm text-muted-foreground">{t('Enter the mobile number used to buy or receive tickets. We will text you a code.')}</p>

            {lookupPhone ? (
                <form onSubmit={verify} className="mt-4 grid gap-4">
                    <Field label={t('Enter the 6-digit code')} htmlFor="lookup-code" hint={t('Sent by SMS to :phone', { phone: lookupPhone })} error={codeForm.errors.code}>
                        <Input
                            id="lookup-code"
                            required
                            inputMode="numeric"
                            autoComplete="one-time-code"
                            pattern="[0-9]{6}"
                            maxLength={6}
                            className="h-12 text-center text-xl font-semibold tracking-[0.5em]"
                            value={codeForm.data.code}
                            onChange={(e) => codeForm.setData('code', e.target.value.replace(/\D/g, ''))}
                        />
                    </Field>
                    <div className="flex flex-wrap gap-2">
                        <Button type="submit" disabled={codeForm.processing}>
                            {t('Show my tickets')}
                        </Button>
                        <Button type="button" variant="ghost" onClick={() => router.delete(route('tickets.find.cancel'), { preserveScroll: true })}>
                            {t('Use another number')}
                        </Button>
                    </div>
                </form>
            ) : (
                <form onSubmit={sendCode} className="mt-4 grid gap-4">
                    <Field label={t('Mobile number')} htmlFor="lookup-phone" error={phoneForm.errors.phone}>
                        <PhoneInput id="lookup-phone" value={phoneForm.data.phone} onChange={(value) => phoneForm.setData('phone', value)} />
                    </Field>
                    <Button type="submit" disabled={phoneForm.processing} className="justify-self-start">
                        {t('Send code')}
                    </Button>
                </form>
            )}
        </Card>
    );
}

/**
 * Collect the new holder's contact details and keep the form open on errors. A successful
 * transfer replaces the original ticket.
 */
function TransferDialog({ ticket, open, onOpenChange }: { ticket: TicketPassData; open: boolean; onOpenChange: (open: boolean) => void }) {
    const { t } = useTrans();
    const form = useForm({ name: '', phone: '', email: '' });

    const submit = (e: FormEvent) => {
        e.preventDefault();
        form.post(route('tickets.transfer', ticket.ulid), {
            preserveScroll: true,
            onSuccess: () => {
                form.reset();
                onOpenChange(false);
            },
        });
    };

    return (
        <Dialog open={open} onOpenChange={onOpenChange}>
            <DialogContent title={t('Transfer ticket')} description={t('The new holder gets a fresh ticket by SMS. Your copy stops working straight away. This cannot be undone.')}>
                <form onSubmit={submit} className="grid gap-4">
                    <Field label={t('Their full name')} htmlFor="transfer-name" error={form.errors.name}>
                        <Input id="transfer-name" required value={form.data.name} onChange={(e) => form.setData('name', e.target.value)} />
                    </Field>
                    <Field label={t('Their mobile number')} htmlFor="transfer-phone" error={form.errors.phone}>
                        <PhoneInput id="transfer-phone" value={form.data.phone} onChange={(value) => form.setData('phone', value)} />
                    </Field>
                    <Field label={`${t('Their email')} (${t('optional')})`} htmlFor="transfer-email" error={form.errors.email}>
                        <Input id="transfer-email" type="email" value={form.data.email} onChange={(e) => form.setData('email', e.target.value)} />
                    </Field>
                    <Button type="submit" size="lg" disabled={form.processing}>
                        <Send /> {t('Send ticket')}
                    </Button>
                </form>
            </DialogContent>
        </Dialog>
    );
}

function TicketActions({ ticket }: { ticket: TicketPassData }) {
    const { t } = useTrans();
    const [transferOpen, setTransferOpen] = useState(false);
    const actionClass = cn(buttonVariants({ variant: 'outline', size: 'sm' }), 'h-auto flex-col gap-1 py-3 text-xs');

    return (
        <div className={cn('mx-auto mt-4 grid max-w-sm gap-2', ticket.links.apple || ticket.links.google || ticket.can_transfer ? 'grid-cols-3' : 'grid-cols-2')}>
            {ticket.links.apple && (
                <a href={ticket.links.apple} className={actionClass}>
                    <Wallet /> {t('Apple Wallet')}
                </a>
            )}
            {ticket.links.google && (
                <a href={ticket.links.google} className={actionClass}>
                    <Wallet /> {t('Google Wallet')}
                </a>
            )}
            <a href={ticket.links.pdf} className={actionClass} target="_blank" rel="noopener">
                <Download /> {t('PDF')}
            </a>
            <Button variant="outline" size="sm" className="h-auto flex-col gap-1 py-3 text-xs" onClick={() => router.post(route('tickets.resend', ticket.ulid), {}, { preserveScroll: true })}>
                <Smartphone /> {t('Resend')}
            </Button>
            {ticket.can_transfer && (
                <>
                    <Button variant="outline" size="sm" className="h-auto flex-col gap-1 py-3 text-xs" onClick={() => setTransferOpen(true)}>
                        <Send /> {t('Transfer')}
                    </Button>
                    <TransferDialog ticket={ticket} open={transferOpen} onOpenChange={setTransferOpen} />
                </>
            )}
            {ticket.transfer_blocked && <p className="col-span-full text-center text-xs text-muted-foreground">{ticket.transfer_blocked}</p>}
        </div>
    );
}

/**
 * One card per event on the left; that event's tickets one at a time on the right.
 */
function TicketList({ tickets }: { tickets: TicketPassData[] }) {
    const { t, locale } = useTrans();
    const events = useMemo(() => {
        const grouped = new Map<string, TicketPassData[]>();
        tickets.forEach((ticket) => grouped.set(ticket.event_slug, [...(grouped.get(ticket.event_slug) ?? []), ticket]));

        return [...grouped.entries()].map(([slug, items]) => ({ slug, tickets: items }));
    }, [tickets]);
    const [activeSlug, setActiveSlug] = useState(events[0]?.slug);
    const active = events.find((event) => event.slug === activeSlug) ?? events[0];

    return (
        <div className="grid gap-6 lg:grid-cols-[18rem_1fr] lg:gap-8">
            {events.length > 1 && (
                <ul className="-mx-4 flex gap-3 overflow-x-auto px-4 pb-1 [scrollbar-width:none] lg:mx-0 lg:flex-col lg:px-0">
                    {events.map((event) => {
                        const first = event.tickets[0];
                        const used = event.tickets.filter((ticket) => ticket.status === 'used').length;

                        return (
                            <li key={event.slug} className="w-64 shrink-0 lg:w-auto">
                                <button
                                    type="button"
                                    onClick={() => setActiveSlug(event.slug)}
                                    className={cn('w-full rounded-xl border p-4 text-left transition-colors', event.slug === active.slug ? 'border-primary bg-accent/50' : 'hover:bg-muted/50')}
                                    aria-pressed={event.slug === active.slug}
                                >
                                    <p className="line-clamp-1 font-semibold">{first.event_title}</p>
                                    <p className="text-sm text-muted-foreground">{formatEventDate(first.starts_at, locale)}</p>
                                    <div className="mt-2 flex flex-wrap gap-1.5">
                                        {first.event_cancelled && <Badge variant="destructive">{t('Cancelled')}</Badge>}
                                        <Badge variant="outline">{t(event.tickets.length === 1 ? ':count ticket' : ':count tickets', { count: event.tickets.length })}</Badge>
                                        {used > 0 && <Badge variant="success">{t(':count checked in', { count: used })}</Badge>}
                                    </div>
                                </button>
                            </li>
                        );
                    })}
                </ul>
            )}

            <div className={cn(events.length === 1 && 'lg:col-span-2')}>
                <TicketPager tickets={active.tickets} renderBelow={(ticket) => !ticket.is_past && !ticket.event_cancelled && <TicketActions ticket={ticket} />} />
            </div>
        </div>
    );
}

/**
 * Find tickets by verified phone number and group them by event so buyers can switch passes
 * at the gate.
 */
export default function TicketsIndex({ tickets, phones, lookupPhone }: TicketsProps) {
    const { t } = useTrans();
    const upcoming = tickets.filter((ticket) => !ticket.is_past);
    const past = tickets.filter((ticket) => ticket.is_past);

    return (
        <>
            <Head title={t('My tickets')} />

            <div className="mx-auto max-w-5xl px-4 py-8">
                <div className="flex flex-wrap items-center justify-between gap-3">
                    <h1 className="text-2xl font-bold tracking-tight">{t('My tickets')}</h1>
                    {(tickets.length > 0 || phones.length > 0) && (
                        <Button variant="outline" size="sm" onClick={() => router.delete(route('tickets.clear'))} title={t('Hide these tickets and look up a number again')}>
                            <RotateCcw /> {t('Refresh')}
                        </Button>
                    )}
                </div>

                {tickets.length === 0 && phones.length === 0 ? (
                    <div className="mt-8">
                        <FindByPhone lookupPhone={lookupPhone} />
                    </div>
                ) : (
                    <>
                        <Tabs defaultValue="upcoming" className="mt-6">
                            <TabsList>
                                <TabsTrigger value="upcoming">
                                    {t('Upcoming')} ({upcoming.length})
                                </TabsTrigger>
                                <TabsTrigger value="past">
                                    {t('Past')} ({past.length})
                                </TabsTrigger>
                            </TabsList>

                            <TabsContent value="upcoming" className="mt-6">
                                {upcoming.length > 0 ? (
                                    <TicketList tickets={upcoming} />
                                ) : (
                                    <EmptyState
                                        icon={<Ticket />}
                                        title={t('No upcoming tickets')}
                                        body={phones.length > 0 ? t('No tickets held by :phones yet.', { phones: phones.join(', ') }) : t('Tickets you buy will show up here.')}
                                        action={
                                            <Link href={route('events.index')} className="font-semibold text-primary hover:underline">
                                                {t('Browse events')}
                                            </Link>
                                        }
                                    />
                                )}
                            </TabsContent>

                            <TabsContent value="past" className="mt-6">
                                {past.length > 0 ? (
                                    <TicketList tickets={past} />
                                ) : (
                                    <EmptyState icon={<Ticket />} title={t('No past events yet')} body={t('Events you attend will show up here.')} />
                                )}
                            </TabsContent>
                        </Tabs>

                        <div className="mt-12 max-w-md">
                            {phones.length > 0 && <p className="mb-3 text-sm text-muted-foreground">{t('Showing tickets for :phones', { phones: phones.join(', ') })}</p>}
                            <FindByPhone lookupPhone={lookupPhone} compact />
                        </div>
                    </>
                )}
            </div>
        </>
    );
}

TicketsIndex.layout = (page: ReactNode) => <PublicLayout>{page}</PublicLayout>;
