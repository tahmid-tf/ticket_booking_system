import { Head, Link, router, useForm } from '@inertiajs/react';
import { Lock, RotateCcw, Search, Trash2 } from 'lucide-react';
import { useState, type FormEvent } from 'react';
import { Pagination, type Paginated } from '@/components/pagination';
import { Button } from '@/components/ui/button';
import { Field, Input, NativeSelect } from '@/components/ui/input';
import { Dialog, DialogContent } from '@/components/ui/overlay';
import { Badge, Card, EmptyState } from '@/components/ui/primitives';
import { useTrans } from '@/hooks/use-trans';
import OrganizerLayout from '@/layouts/organizer-layout';
import { formatEventDate, formatTime } from '@/lib/dates';

interface DeletionRow {
    id: number;
    deleted_at: string;
    ticket_number: string;
    ticket_type: string | null;
    seat: string | null;
    holder: string | null;
    phone: string | null;
    event: string;
    order_reference: string;
    order_ulid: string | null;
    reason: string;
    deleted_by: string;
    restoration: { by: string; at: string; reason: string } | null;
}

interface Props {
    deletions: Paginated<DeletionRow>;
    filters: { search: string; event: string };
    events: { ulid: string; title: string }[];
    canRestore: boolean;
}

function RestoreDialog({ row, onClose }: { row: DeletionRow; onClose: () => void }) {
    const { t } = useTrans();
    const form = useForm({ reason: '' });

    const submit = (e: FormEvent) => {
        e.preventDefault();
        form.post(route('organizer.deleted-tickets.restore', row.id), { preserveScroll: true, onSuccess: onClose });
    };

    return (
        <Dialog open onOpenChange={(open) => !open && onClose()}>
            <DialogContent title={t('Restore ticket :number?', { number: row.ticket_number })} description={t('The ticket for :name works at the gate again with the same QR code and barcode, and its place is taken off sale.', { name: row.holder ?? t('this holder') })}>
                <form onSubmit={submit} className="grid gap-4">
                    <Field label={t('Why are you restoring this ticket?')} htmlFor="restore-reason" error={form.errors.reason}>
                        <textarea
                            id="restore-reason"
                            required
                            minLength={3}
                            maxLength={500}
                            rows={3}
                            placeholder={t('For example: deleted by mistake')}
                            value={form.data.reason}
                            onChange={(e) => form.setData('reason', e.target.value)}
                            className="w-full rounded-lg border border-input bg-background px-3.5 py-2.5 text-base outline-none focus-visible:border-ring focus-visible:ring-3 focus-visible:ring-ring/25 sm:text-sm"
                        />
                    </Field>
                    <div className="flex flex-wrap justify-end gap-2">
                        <Button type="button" variant="outline" onClick={onClose}>
                            {t('Cancel')}
                        </Button>
                        <Button type="submit" disabled={form.processing || form.data.reason.trim().length < 3}>
                            <RotateCcw /> {t('Restore ticket')}
                        </Button>
                    </div>
                </form>
            </DialogContent>
        </Dialog>
    );
}

/**
 * Review why tickets were deleted and restore eligible tickets when their places are still
 * available.
 */
export default function DeletedTickets({ deletions, filters, events, canRestore }: Props) {
    const { t, locale } = useTrans();
    const [search, setSearch] = useState(filters.search);
    const [restoring, setRestoring] = useState<DeletionRow | null>(null);

    const apply = (changes: Partial<Props['filters']>) => {
        const next = { ...filters, search, ...changes };
        router.get(route('organizer.deleted-tickets.index'), Object.fromEntries(Object.entries(next).filter(([, value]) => value !== '')), { preserveState: true, preserveScroll: true, replace: true });
    };

    return (
        <OrganizerLayout title={t('Deleted tickets')}>
            <Head title={t('Deleted tickets')} />

            <div className="grid gap-4">
                <p className="flex items-center gap-2 text-sm text-muted-foreground">
                    <Lock className="size-4 shrink-0" aria-hidden /> {t('Every deleted and restored ticket is recorded here with the reason and who did it. These records cannot be edited or removed.')}
                </p>

                <div className="flex flex-wrap items-center gap-2">
                    <form
                        className="flex min-w-[16rem] flex-1 gap-2"
                        onSubmit={(e: FormEvent) => {
                            e.preventDefault();
                            apply({});
                        }}
                    >
                        <Input aria-label={t('Search deleted tickets')} placeholder={t('Ticket number, order, name, phone, reason or team member')} value={search} onChange={(e) => setSearch(e.target.value)} />
                        <Button type="submit" variant="outline" aria-label={t('Search')}>
                            <Search />
                        </Button>
                    </form>
                    <NativeSelect aria-label={t('Event')} value={filters.event} onChange={(e) => apply({ event: e.target.value })} className="w-auto max-w-[16rem]">
                        <option value="">{t('All events')}</option>
                        {events.map((event) => (
                            <option key={event.ulid} value={event.ulid}>
                                {event.title}
                            </option>
                        ))}
                    </NativeSelect>
                </div>

                {deletions.data.length === 0 ? (
                    <EmptyState icon={<Trash2 />} title={filters.search || filters.event ? t('No deleted tickets match') : t('No tickets deleted yet')} body={t('Tickets deleted from an order appear here.')} />
                ) : (
                    <Card className="overflow-hidden">
                        <div className="relative overflow-x-auto">
                            <table className="w-full min-w-[64rem] text-sm">
                                <thead className="border-b bg-muted/40 text-left text-muted-foreground">
                                    <tr>
                                        <th scope="col" className="px-4 py-2.5 font-medium">{t('Deleted')}</th>
                                        <th scope="col" className="px-4 py-2.5 font-medium">{t('Ticket')}</th>
                                        <th scope="col" className="px-4 py-2.5 font-medium">{t('Holder')}</th>
                                        <th scope="col" className="px-4 py-2.5 font-medium">{t('Event')}</th>
                                        <th scope="col" className="px-4 py-2.5 font-medium">{t('Order')}</th>
                                        <th scope="col" className="px-4 py-2.5 font-medium">{t('Reason')}</th>
                                        <th scope="col" className="px-4 py-2.5 font-medium">{t('Deleted by')}</th>
                                        <th scope="col" className="px-4 py-2.5 font-medium">{t('Status')}</th>
                                    </tr>
                                </thead>
                                <tbody className="divide-y">
                                    {deletions.data.map((row) => (
                                        <tr key={row.id} className="align-top">
                                            <td className="px-4 py-3 whitespace-nowrap text-muted-foreground">
                                                {formatEventDate(row.deleted_at, locale)}
                                                <span className="block text-xs">{formatTime(row.deleted_at, locale)}</span>
                                            </td>
                                            <td className="px-4 py-3">
                                                <span className="font-mono text-xs font-semibold whitespace-nowrap">{row.ticket_number}</span>
                                                <span className="block text-xs text-muted-foreground">
                                                    {row.ticket_type}
                                                    {row.seat && ` · ${t('Seat :seat', { seat: row.seat })}`}
                                                </span>
                                            </td>
                                            <td className="px-4 py-3">
                                                {row.holder ?? '—'}
                                                {row.phone && <span className="block text-xs text-muted-foreground">{row.phone}</span>}
                                            </td>
                                            <td className="max-w-[12rem] truncate px-4 py-3">{row.event}</td>
                                            <td className="px-4 py-3">
                                                {row.order_ulid ? (
                                                    <Link href={route('organizer.orders.show', row.order_ulid)} className="font-mono text-xs font-semibold hover:underline">
                                                        #{row.order_reference}
                                                    </Link>
                                                ) : (
                                                    <span className="font-mono text-xs">#{row.order_reference}</span>
                                                )}
                                            </td>
                                            <td className="max-w-[18rem] px-4 py-3 whitespace-pre-line">{row.reason}</td>
                                            <td className="px-4 py-3">{row.deleted_by}</td>
                                            <td className="px-4 py-3">
                                                {row.restoration ? (
                                                    <div className="max-w-[16rem]">
                                                        <Badge variant="success">{t('Restored')}</Badge>
                                                        <span className="mt-1 block text-xs text-muted-foreground">
                                                            {t('by :name, :time', { name: row.restoration.by, time: `${formatEventDate(row.restoration.at, locale)} ${formatTime(row.restoration.at, locale)}` })}
                                                        </span>
                                                        <span className="block text-xs whitespace-pre-line">“{row.restoration.reason}”</span>
                                                    </div>
                                                ) : (
                                                    <div className="flex flex-wrap items-center gap-2">
                                                        <Badge variant="destructive">{t('Deleted')}</Badge>
                                                        {canRestore && (
                                                            <Button variant="outline" size="sm" onClick={() => setRestoring(row)}>
                                                                <RotateCcw /> {t('Restore')}
                                                            </Button>
                                                        )}
                                                    </div>
                                                )}
                                            </td>
                                        </tr>
                                    ))}
                                </tbody>
                            </table>
                        </div>
                    </Card>
                )}

                <Pagination page={deletions} />
            </div>

            {restoring && <RestoreDialog row={restoring} onClose={() => setRestoring(null)} />}
        </OrganizerLayout>
    );
}
