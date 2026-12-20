import { Head, Link, router, useForm } from '@inertiajs/react';
import { Check, Download, FileSpreadsheet, Mail, MessageSquare, Search, Send, Users } from 'lucide-react';
import { useEffect, useState, type FormEvent } from 'react';
import { MoneyStatusBadge, TicketStatusBadge } from '@/components/organizer/status-badges';
import { Pagination, type Paginated } from '@/components/pagination';
import { Button, buttonVariants } from '@/components/ui/button';
import { Field, Input, NativeSelect } from '@/components/ui/input';
import { Dialog, DialogContent } from '@/components/ui/overlay';
import { Badge, Card, EmptyState } from '@/components/ui/primitives';
import { useTrans } from '@/hooks/use-trans';
import OrganizerLayout from '@/layouts/organizer-layout';
import { formatEventDate, formatTime } from '@/lib/dates';
import { formatMoney } from '@/lib/money';
import { cn } from '@/lib/utils';

interface TicketRow {
    ulid: string;
    holder: string | null;
    phone: string | null;
    email: string | null;
    type: string | null;
    seat: string | null;
    number: string;
    status: string;
    checked_in_at: string | null;
    order: { ulid: string; reference: string } | null;
}

interface MessageRow {
    ulid: string;
    channel: 'email' | 'sms';
    subject: string | null;
    body: string;
    recipients: number;
    sent: number;
    failed: number;
    cost: number;
    status: string;
    by: string | null;
    created_at: string;
}

interface Quote {
    recipients: number;
    segments: number;
    messages: number;
    free_messages: number;
    unit_price: number;
    cost: number;
    vat: number;
    total: number;
    allowance_left: number;
}

interface Props {
    events: { ulid: string; title: string; starts_at: string | null }[];
    event: { ulid: string; title: string } | null;
    filters: { search: string; status: string; event: string };
    tickets: Paginated<TicketRow> | null;
    checkIns: { checked_in: number; not_checked_in: number } | null;
    canMessage: boolean;
    messages: MessageRow[];
}

/** Whether the ticket holder is inside. Void and transferred tickets cannot check in, so they keep their own status. */
function CheckInStatus({ ticket }: { ticket: TicketRow }) {
    const { t, locale } = useTrans();

    if (ticket.status === 'used') {
        return (
            <>
                <Badge variant="success">
                    <Check aria-hidden /> {t('Checked in')}
                </Badge>
                {ticket.checked_in_at && (
                    <span className="mt-1 block text-xs text-muted-foreground">
                        {formatEventDate(ticket.checked_in_at, locale)} · {formatTime(ticket.checked_in_at, locale)}
                    </span>
                )}
            </>
        );
    }

    return ticket.status === 'valid' ? <Badge variant="outline">{t('Not checked in')}</Badge> : <TicketStatusBadge status={ticket.status} />;
}

type Channel = 'email' | 'sms';

function xsrfToken(): string {
    return decodeURIComponent(document.cookie.split('; ').find((row) => row.startsWith('XSRF-TOKEN='))?.split('=')[1] ?? '');
}

/**
 * Preview the audience size and cost before sending. Cancel the previous quote when the
 * message changes so a slow response cannot replace a newer estimate.
 */
function MessageDialog({ event, open, onOpenChange }: { event: NonNullable<Props['event']>; open: boolean; onOpenChange: (open: boolean) => void }) {
    const { t, locale } = useTrans();
    const form = useForm<{ channel: Channel; audience: string; subject: string; body: string }>({ channel: 'email', audience: 'all', subject: '', body: '' });
    const [quote, setQuote] = useState<Quote | null>(null);
    const { channel, audience, body } = form.data;

    // Price the message as it is written (debounced).
    useEffect(() => {
        if (!open) {
            return;
        }

        const controller = new AbortController();
        const timer = setTimeout(() => {
            fetch(route('organizer.attendees.quote', event.ulid), {
                method: 'POST',
                signal: controller.signal,
                headers: { Accept: 'application/json', 'Content-Type': 'application/json', 'X-XSRF-TOKEN': xsrfToken() },
                body: JSON.stringify({ channel, audience, body }),
            })
                .then((response) => (response.ok ? response.json() : null))
                .then(setQuote)
                .catch(() => undefined);
        }, 350);

        return () => {
            clearTimeout(timer);
            controller.abort();
        };
    }, [open, event.ulid, channel, audience, body]);

    const submit = (e: FormEvent) => {
        e.preventDefault();
        form.post(route('organizer.attendees.message', event.ulid), {
            preserveScroll: true,
            onSuccess: () => {
                form.reset();
                onOpenChange(false);
            },
        });
    };

    const money = (paisa: number) => formatMoney(paisa, { locale });

    return (
        <Dialog open={open} onOpenChange={onOpenChange}>
            <DialogContent title={t('Message attendees')} description={event.title}>
                <form onSubmit={submit} className="grid gap-4">
                    <div className="grid grid-cols-2 gap-2" role="radiogroup" aria-label={t('Send by')}>
                        {(['email', 'sms'] as const).map((option) => (
                            <label key={option} className="flex cursor-pointer items-center gap-2 rounded-lg border p-3 has-checked:border-primary has-checked:bg-primary/5">
                                <input type="radio" name="channel" className="sr-only" checked={channel === option} onChange={() => form.setData('channel', option)} />
                                {option === 'email' ? <Mail className="size-4" aria-hidden /> : <MessageSquare className="size-4" aria-hidden />}
                                <span className="font-medium">{option === 'email' ? t('Email (free)') : t('SMS')}</span>
                            </label>
                        ))}
                    </div>

                    <Field label={t('Send to')} htmlFor="audience">
                        <NativeSelect id="audience" value={audience} onChange={(e) => form.setData('audience', e.target.value)}>
                            <option value="all">{t('Everyone with a ticket')}</option>
                            <option value="not_checked_in">{t('People who have not checked in')}</option>
                            <option value="checked_in">{t('People who have checked in')}</option>
                        </NativeSelect>
                    </Field>

                    {channel === 'email' && (
                        <Field label={t('Subject')} htmlFor="subject" error={form.errors.subject}>
                            <Input id="subject" required maxLength={150} value={form.data.subject} onChange={(e) => form.setData('subject', e.target.value)} />
                        </Field>
                    )}

                    <Field
                        label={t('Message')}
                        htmlFor="body"
                        error={form.errors.body}
                        hint={channel === 'sms' && quote ? t(':chars characters · :parts SMS part(s) each. Bangla uses more parts than English.', { chars: body.length, parts: quote.segments }) : undefined}
                    >
                        <textarea
                            id="body"
                            required
                            rows={channel === 'sms' ? 4 : 7}
                            maxLength={channel === 'sms' ? 480 : 5000}
                            value={body}
                            onChange={(e) => form.setData('body', e.target.value)}
                            className="w-full rounded-lg border bg-background px-3 py-2 text-sm focus-visible:ring-2 focus-visible:ring-ring focus-visible:outline-none"
                        />
                    </Field>

                    {quote && (
                        <div className="rounded-lg bg-muted/60 p-3 text-sm" aria-live="polite">
                            {channel === 'email' ? (
                                <p>{t('Goes to :count email addresses. Email is free.', { count: quote.recipients })}</p>
                            ) : (
                                <dl className="grid gap-1">
                                    <div className="flex justify-between">
                                        <dt>{t(':people people × :parts part(s)', { people: quote.recipients, parts: quote.segments })}</dt>
                                        <dd className="tabular-nums">{t(':count SMS', { count: quote.messages })}</dd>
                                    </div>
                                    <div className="flex justify-between text-muted-foreground">
                                        <dt>{t('Included in your plan (:left left this month)', { left: quote.allowance_left })}</dt>
                                        <dd className="tabular-nums">−{quote.free_messages}</dd>
                                    </div>
                                    <div className="flex justify-between text-muted-foreground">
                                        <dt>{t(':count × :price', { count: quote.messages - quote.free_messages, price: money(quote.unit_price) })}</dt>
                                        <dd className="tabular-nums">{money(quote.cost)}</dd>
                                    </div>
                                    {quote.vat > 0 && (
                                        <div className="flex justify-between text-muted-foreground">
                                            <dt>{t('VAT')}</dt>
                                            <dd className="tabular-nums">{money(quote.vat)}</dd>
                                        </div>
                                    )}
                                    <div className="flex justify-between border-t pt-1 font-semibold">
                                        <dt>{t('Taken from your earnings')}</dt>
                                        <dd className="tabular-nums">{money(quote.total)}</dd>
                                    </div>
                                </dl>
                            )}
                        </div>
                    )}

                    <Button type="submit" size="lg" disabled={form.processing || quote?.recipients === 0}>
                        <Send /> {quote ? quote.recipients === 1 ? t('Send to 1 person') : t('Send to :count people', { count: quote.recipients }) : t('Send')}
                    </Button>
                </form>
            </DialogContent>
        </Dialog>
    );
}

/**
 * Find ticket holders for an event, export the attendee list or send a message to the
 * selected audience.
 */
export default function AttendeesIndex({ events, event, filters, tickets, checkIns, canMessage, messages }: Props) {
    const { t, locale } = useTrans();
    const [search, setSearch] = useState(filters.search);
    const [messaging, setMessaging] = useState(false);

    const apply = (changes: Partial<Props['filters']>) => {
        const next = { ...filters, search, ...changes };
        router.get(route('organizer.attendees.index'), Object.fromEntries(Object.entries(next).filter(([, value]) => value !== '')), { preserveState: true, preserveScroll: true, replace: true });
    };

    const exportQuery = Object.fromEntries(Object.entries({ search: filters.search, status: filters.status }).filter(([, value]) => value !== ''));

    return (
        <OrganizerLayout title={t('Attendees')}>
            <Head title={t('Attendees')} />

            {!event ? (
                <EmptyState icon={<Users />} title={t('No attendees yet')} body={t('Ticket holders appear here once your first tickets sell.')} />
            ) : (
                <div className="grid gap-4">
                    <div className="flex flex-wrap items-center gap-2">
                        <NativeSelect aria-label={t('Event')} value={filters.event} onChange={(e) => apply({ event: e.target.value, search: '', status: '' })} className="w-auto max-w-xs font-medium">
                            {events.map((option) => (
                                <option key={option.ulid} value={option.ulid}>
                                    {option.title}
                                    {option.starts_at ? ` · ${formatEventDate(option.starts_at, locale)}` : ''}
                                </option>
                            ))}
                        </NativeSelect>
                        <div className="ml-auto flex flex-wrap gap-2">
                            <a href={route('organizer.attendees.export-excel', { event: event.ulid, ...exportQuery })} className={buttonVariants({ variant: 'outline' })}>
                                <FileSpreadsheet /> {t('Export Excel')}
                            </a>
                            <a href={route('organizer.attendees.export', { event: event.ulid, ...exportQuery })} className={buttonVariants({ variant: 'outline' })}>
                                <Download /> {t('Export CSV')}
                            </a>
                            {canMessage && (
                                <Button onClick={() => setMessaging(true)}>
                                    <Send /> {t('Message attendees')}
                                </Button>
                            )}
                        </div>
                    </div>

                    {checkIns && (
                        <div className="grid grid-cols-3 gap-2" role="group" aria-label={t('Check-in')}>
                            {[
                                { status: 'active', label: t('Total'), count: checkIns.checked_in + checkIns.not_checked_in },
                                { status: 'used', label: t('Checked in'), count: checkIns.checked_in },
                                { status: 'valid', label: t('Not checked in'), count: checkIns.not_checked_in },
                            ].map(({ status, label, count }) => (
                                <button
                                    key={status}
                                    type="button"
                                    aria-pressed={filters.status === status}
                                    onClick={() => apply({ status: filters.status === status ? '' : status })}
                                    className={cn('rounded-xl border bg-card p-3 text-left transition-colors sm:p-4', filters.status === status ? 'border-primary bg-primary/5' : 'hover:bg-muted/50')}
                                >
                                    <span className="block text-sm text-muted-foreground">{label}</span>
                                    <span className="text-2xl font-bold tabular-nums">{count.toLocaleString()}</span>
                                </button>
                            ))}
                        </div>
                    )}

                    <div className="flex flex-wrap gap-2">
                        <form
                            className="flex min-w-[16rem] flex-1 gap-2"
                            onSubmit={(e: FormEvent) => {
                                e.preventDefault();
                                apply({});
                            }}
                        >
                            <Input aria-label={t('Search attendees')} placeholder={t('Name, phone, email or ticket number')} value={search} onChange={(e) => setSearch(e.target.value)} />
                            <Button type="submit" variant="outline" aria-label={t('Search')}>
                                <Search />
                            </Button>
                        </form>
                        <NativeSelect aria-label={t('Status')} value={filters.status} onChange={(e) => apply({ status: e.target.value })} className="w-auto">
                            <option value="">{t('All tickets')}</option>
                            <option value="active">{t('Valid or checked in')}</option>
                            <option value="valid">{t('Not checked in')}</option>
                            <option value="used">{t('Checked in')}</option>
                            <option value="void">{t('Void')}</option>
                        </NativeSelect>
                    </div>

                    {tickets && tickets.data.length > 0 ? (
                        <Card className="overflow-hidden">
                            <div className="relative overflow-x-auto">
                                <table className="w-full min-w-[48rem] text-sm">
                                    <thead className="border-b bg-muted/40 text-left text-muted-foreground">
                                        <tr>
                                            <th scope="col" className="px-4 py-2.5 font-medium">{t('Name')}</th>
                                            <th scope="col" className="px-4 py-2.5 font-medium">{t('Contact')}</th>
                                            <th scope="col" className="px-4 py-2.5 font-medium">{t('Ticket')}</th>
                                            <th scope="col" className="px-4 py-2.5 font-medium">{t('Ticket number')}</th>
                                            <th scope="col" className="px-4 py-2.5 font-medium">{t('Check-in')}</th>
                                            <th scope="col" className="px-4 py-2.5 font-medium">{t('Order')}</th>
                                        </tr>
                                    </thead>
                                    <tbody className="divide-y">
                                        {tickets.data.map((ticket) => (
                                            <tr key={ticket.ulid} className="hover:bg-muted/30">
                                                <td className="px-4 py-3 font-medium">{ticket.holder ?? '—'}</td>
                                                <td className="px-4 py-3 text-muted-foreground">
                                                    {ticket.phone}
                                                    {ticket.email && <span className="block text-xs">{ticket.email}</span>}
                                                </td>
                                                <td className="px-4 py-3">
                                                    {ticket.type}
                                                    {ticket.seat && <span className="block text-xs text-muted-foreground">{t('Seat :seat', { seat: ticket.seat })}</span>}
                                                </td>
                                                <td className="px-4 py-3 font-mono text-xs font-semibold">{ticket.number}</td>
                                                <td className="px-4 py-3">
                                                    <CheckInStatus ticket={ticket} />
                                                </td>
                                                <td className="px-4 py-3">
                                                    {ticket.order && (
                                                        <Link href={route('organizer.orders.show', ticket.order.ulid)} className="font-mono text-xs hover:underline">
                                                            #{ticket.order.reference}
                                                        </Link>
                                                    )}
                                                </td>
                                            </tr>
                                        ))}
                                    </tbody>
                                </table>
                            </div>
                        </Card>
                    ) : (
                        <EmptyState icon={<Search />} title={t('No attendees match')} />
                    )}

                    {tickets && <Pagination page={tickets} />}

                    {messages.length > 0 && (
                        <Card className="p-5">
                            <h2 className="mb-3 font-semibold">{t('Messages sent')}</h2>
                            <ul className="divide-y text-sm">
                                {messages.map((message) => (
                                    <li key={message.ulid} className="flex flex-wrap items-center gap-3 py-2.5">
                                        {message.channel === 'email' ? <Mail className="size-4 text-muted-foreground" aria-label={t('Email')} /> : <MessageSquare className="size-4 text-muted-foreground" aria-label={t('SMS')} />}
                                        <div className="min-w-0 flex-1">
                                            <p className="truncate font-medium">{message.subject ?? message.body}</p>
                                            <p className="text-xs text-muted-foreground">
                                                {t(':sent of :total delivered', { sent: message.sent, total: message.recipients })}
                                                {message.failed > 0 && ` · ${t(':count failed', { count: message.failed })}`}
                                                {message.cost > 0 && ` · ${formatMoney(message.cost, { locale })}`}
                                                {message.by && ` · ${message.by}`}
                                            </p>
                                        </div>
                                        <MoneyStatusBadge status={message.status} />
                                        <span className="text-muted-foreground">
                                            {formatEventDate(message.created_at, locale)} {formatTime(message.created_at, locale)}
                                        </span>
                                    </li>
                                ))}
                            </ul>
                        </Card>
                    )}
                </div>
            )}

            {event && canMessage && <MessageDialog event={event} open={messaging} onOpenChange={setMessaging} />}
        </OrganizerLayout>
    );
}
