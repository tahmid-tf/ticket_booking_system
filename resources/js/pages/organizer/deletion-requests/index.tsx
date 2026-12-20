import { Head, Link, router, useForm, usePage } from '@inertiajs/react';
import { Check, Inbox, X } from 'lucide-react';
import { useState, type FormEvent } from 'react';
import { Pagination, type Paginated } from '@/components/pagination';
import { Button } from '@/components/ui/button';
import { Field } from '@/components/ui/input';
import { Dialog, DialogContent } from '@/components/ui/overlay';
import { Badge, Card, EmptyState } from '@/components/ui/primitives';
import { useTrans } from '@/hooks/use-trans';
import type { SharedProps } from '@/types';
import OrganizerLayout from '@/layouts/organizer-layout';
import { formatEventDate, formatTime } from '@/lib/dates';

interface RequestRow {
    id: number;
    status: 'pending' | 'approved' | 'rejected';
    requested_at: string;
    requested_by: string;
    reason: string;
    ticket_number: string | null;
    ticket_type: string | null;
    holder: string | null;
    event: string | null;
    order_reference: string | null;
    order_ulid: string | null;
    decided_by: string | null;
    decided_at: string | null;
    decision_note: string | null;
}

interface Props {
    requests: Paginated<RequestRow>;
    canDecide: boolean;
}

function ApproveDialog({ row, onClose }: { row: RequestRow; onClose: () => void }) {
    const { t } = useTrans();
    const refundsOn = usePage<SharedProps>().props.organization?.features.refunds ?? false;
    const [processing, setProcessing] = useState(false);

    const approve = () =>
        router.post(route('organizer.deletion-requests.approve', row.id), {}, { preserveScroll: true, onStart: () => setProcessing(true), onFinish: () => setProcessing(false), onSuccess: onClose });

    return (
        <Dialog open onOpenChange={(open) => !open && onClose()}>
            <DialogContent title={t('Delete ticket :number?', { number: row.ticket_number ?? '' })} description={t('You can restore it later from Deleted tickets.')}>
                <ul className="grid gap-1 rounded-lg border border-destructive/30 bg-destructive/10 p-3 text-sm">
                    <li>{t('The ticket for :name stops working at the gate straight away, including printed copies.', { name: row.holder ?? t('this holder') })}</li>
                    <li>{t('Its place goes back on sale.')}</li>
                    <li>{refundsOn ? t('No money is refunded. Use Refund on this order if the buyer should get money back.') : t('No money is refunded.')}</li>
                </ul>
                <div className="mt-4 flex justify-end gap-2">
                    <Button variant="outline" onClick={onClose}>
                        {t('Cancel')}
                    </Button>
                    <Button variant="destructive" onClick={approve} disabled={processing}>
                        <Check /> {t('Approve and delete')}
                    </Button>
                </div>
            </DialogContent>
        </Dialog>
    );
}

function RejectDialog({ row, onClose }: { row: RequestRow; onClose: () => void }) {
    const { t } = useTrans();
    const form = useForm({ note: '' });

    const submit = (event: FormEvent) => {
        event.preventDefault();
        form.post(route('organizer.deletion-requests.reject', row.id), { preserveScroll: true, onSuccess: onClose });
    };

    return (
        <Dialog open onOpenChange={(open) => !open && onClose()}>
            <DialogContent title={t('Reject this request?')} description={t('Ticket :number keeps working.', { number: row.ticket_number ?? '' })}>
                <form onSubmit={submit} className="grid gap-4">
                    <Field label={t('Note for :name (optional)', { name: row.requested_by })} htmlFor="reject-note" error={form.errors.note}>
                        <textarea
                            id="reject-note"
                            maxLength={500}
                            rows={3}
                            value={form.data.note}
                            onChange={(event) => form.setData('note', event.target.value)}
                            className="w-full rounded-lg border border-input bg-background px-3.5 py-2.5 text-base outline-none focus-visible:border-ring focus-visible:ring-3 focus-visible:ring-ring/25 sm:text-sm"
                        />
                    </Field>
                    <div className="flex justify-end gap-2">
                        <Button type="button" variant="outline" onClick={onClose}>
                            {t('Cancel')}
                        </Button>
                        <Button type="submit" disabled={form.processing}>
                            <X /> {t('Reject request')}
                        </Button>
                    </div>
                </form>
            </DialogContent>
        </Dialog>
    );
}

/**
 * Review requests to delete tickets. Approving a request also deletes the ticket.
 */
export default function DeletionRequests({ requests, canDecide }: Props) {
    const { t, locale } = useTrans();
    const [approving, setApproving] = useState<RequestRow | null>(null);
    const [rejecting, setRejecting] = useState<RequestRow | null>(null);
    const when = (iso: string) => `${formatEventDate(iso, locale)} ${formatTime(iso, locale)}`;

    return (
        <OrganizerLayout title={t('Deletion requests')}>
            <Head title={t('Deletion requests')} />

            <div className="grid gap-4">
                <p className="text-sm text-muted-foreground">
                    {canDecide ? t('Managers ask here when a ticket should be deleted. Nothing changes until you approve.') : t('Your requests to delete tickets. An owner approves or rejects each one.')}
                </p>

                {requests.data.length === 0 ? (
                    <EmptyState icon={<Inbox />} title={t('No deletion requests')} body={t('Requests from managers appear here.')} />
                ) : (
                    <Card className="overflow-hidden">
                        <div className="relative overflow-x-auto">
                            <table className="w-full min-w-[60rem] text-sm">
                                <thead className="border-b bg-muted/40 text-left text-muted-foreground">
                                    <tr>
                                        <th scope="col" className="px-4 py-2.5 font-medium">{t('Requested')}</th>
                                        <th scope="col" className="px-4 py-2.5 font-medium">{t('Ticket')}</th>
                                        <th scope="col" className="px-4 py-2.5 font-medium">{t('Event')}</th>
                                        <th scope="col" className="px-4 py-2.5 font-medium">{t('Order')}</th>
                                        <th scope="col" className="px-4 py-2.5 font-medium">{t('Reason')}</th>
                                        <th scope="col" className="px-4 py-2.5 font-medium">{t('Status')}</th>
                                    </tr>
                                </thead>
                                <tbody className="divide-y">
                                    {requests.data.map((row) => (
                                        <tr key={row.id} className="align-top">
                                            <td className="px-4 py-3 whitespace-nowrap">
                                                {row.requested_by}
                                                <span className="block text-xs text-muted-foreground">{when(row.requested_at)}</span>
                                            </td>
                                            <td className="px-4 py-3">
                                                <span className="font-mono text-xs font-semibold whitespace-nowrap">{row.ticket_number}</span>
                                                <span className="block text-xs text-muted-foreground">{[row.holder, row.ticket_type].filter(Boolean).join(' · ')}</span>
                                            </td>
                                            <td className="max-w-[12rem] truncate px-4 py-3">{row.event}</td>
                                            <td className="px-4 py-3">
                                                {row.order_ulid && (
                                                    <Link href={route('organizer.orders.show', row.order_ulid)} className="font-mono text-xs font-semibold hover:underline">
                                                        #{row.order_reference}
                                                    </Link>
                                                )}
                                            </td>
                                            <td className="max-w-[18rem] px-4 py-3 whitespace-pre-line">{row.reason}</td>
                                            <td className="px-4 py-3">
                                                {row.status === 'pending' ? (
                                                    <div className="flex items-center gap-2">
                                                        <Badge variant="warning">{t('Waiting')}</Badge>
                                                        {canDecide && (
                                                            <>
                                                                <Button variant="destructive" size="sm" onClick={() => setApproving(row)}>
                                                                    <Check /> {t('Approve')}
                                                                </Button>
                                                                <Button variant="outline" size="sm" onClick={() => setRejecting(row)}>
                                                                    <X /> {t('Reject')}
                                                                </Button>
                                                            </>
                                                        )}
                                                    </div>
                                                ) : (
                                                    <div className="max-w-[16rem]">
                                                        <Badge variant={row.status === 'approved' ? 'destructive' : 'secondary'}>{row.status === 'approved' ? t('Approved, deleted') : t('Rejected')}</Badge>
                                                        {row.decided_by && row.decided_at && (
                                                            <span className="mt-1 block text-xs text-muted-foreground">{t('by :name, :time', { name: row.decided_by, time: when(row.decided_at) })}</span>
                                                        )}
                                                        {row.decision_note && <span className="block text-xs whitespace-pre-line">“{row.decision_note}”</span>}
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

                <Pagination page={requests} />
            </div>

            {approving && <ApproveDialog row={approving} onClose={() => setApproving(null)} />}
            {rejecting && <RejectDialog row={rejecting} onClose={() => setRejecting(null)} />}
        </OrganizerLayout>
    );
}
