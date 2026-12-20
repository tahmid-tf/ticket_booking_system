import { useForm, usePage } from '@inertiajs/react';
import { AlertTriangle, Send, Trash2 } from 'lucide-react';
import { useEffect, type FormEvent } from 'react';
import { Button } from '@/components/ui/button';
import { Field } from '@/components/ui/input';
import { Dialog, DialogContent } from '@/components/ui/overlay';
import { useTrans } from '@/hooks/use-trans';
import type { SharedProps } from '@/types';

export interface DeletableTicket {
    ulid: string;
    number: string;
    holder: string | null;
    type: string | null;
    deletion_requested?: boolean;
}

/**
 * Warns before deleting a ticket and asks why. With several tickets, the
 * organizer first picks which one. Managers use `asRequest`: the same form
 * sends an owner a deletion request instead of deleting.
 */
export function DeleteTicketDialog({ orderUlid, tickets: allTickets, open, onClose, asRequest = false }: { orderUlid: string; tickets: DeletableTicket[]; open: boolean; onClose: () => void; asRequest?: boolean }) {
    const { t } = useTrans();
    const refundsOn = usePage<SharedProps>().props.organization?.features.refunds ?? false;
    const tickets = asRequest ? allTickets.filter((ticket) => !ticket.deletion_requested) : allTickets;
    const form = useForm({ ticket: tickets[0]?.ulid ?? '', reason: '' });
    const chosen = tickets.find((ticket) => ticket.ulid === form.data.ticket);

    useEffect(() => {
        if (open) {
            form.setData({ ticket: tickets[0]?.ulid ?? '', reason: '' });
            form.clearErrors();
        }
        // eslint-disable-next-line react-hooks/exhaustive-deps
    }, [open]);

    /**
     * Send the same reason through either workflow. A request leaves the ticket valid until
     * a reviewer approves it.
     */
    const submit = (e: FormEvent) => {
        e.preventDefault();

        if (!chosen) {
            return;
        }

        form.transform(({ reason }) => ({ reason }));

        if (asRequest) {
            form.post(route('organizer.orders.tickets.deletion-requests.store', [orderUlid, chosen.ulid]), { preserveScroll: true, onSuccess: onClose });

            return;
        }

        form.delete(route('organizer.orders.tickets.destroy', [orderUlid, chosen.ulid]), {
            preserveScroll: true,
            onSuccess: onClose,
        });
    };

    if (tickets.length === 0) {
        return (
            <Dialog open={open} onOpenChange={(next) => !next && onClose()}>
                <DialogContent title={t('Deletion already requested')} description={t('Every ticket on this order is already waiting for an owner to answer.')}>
                    <div className="flex justify-end">
                        <Button onClick={onClose}>{t('Close')}</Button>
                    </div>
                </DialogContent>
            </Dialog>
        );
    }

    const title = asRequest
        ? tickets.length === 1
            ? t('Ask to delete ticket :number?', { number: tickets[0].number })
            : t('Ask to delete a ticket?')
        : tickets.length === 1
          ? t('Delete ticket :number?', { number: tickets[0].number })
          : t('Delete a ticket?');

    return (
        <Dialog open={open} onOpenChange={(next) => !next && onClose()}>
            <DialogContent title={title} description={asRequest ? t('An owner approves or rejects your request. The ticket keeps working until then.') : t('You can restore it later from Deleted tickets.')}>
                <form onSubmit={submit} className="grid gap-4">
                    {tickets.length > 1 && (
                        <fieldset className="grid gap-2">
                            <legend className="mb-1 text-sm font-medium">{t('Which ticket?')}</legend>
                            {tickets.map((ticket) => (
                                <label key={ticket.ulid} className="flex items-center gap-3 rounded-lg border p-3 text-sm has-checked:border-destructive">
                                    <input type="radio" name="ticket" className="accent-destructive" checked={form.data.ticket === ticket.ulid} onChange={() => form.setData('ticket', ticket.ulid)} />
                                    <span className="font-mono text-xs font-semibold">{ticket.number}</span>
                                    <span className="min-w-0 flex-1 truncate">{ticket.holder ?? '—'}</span>
                                    {ticket.type && <span className="text-muted-foreground">{ticket.type}</span>}
                                </label>
                            ))}
                        </fieldset>
                    )}

                    <div className="flex gap-3 rounded-lg border border-destructive/30 bg-destructive/10 p-3 text-sm">
                        <AlertTriangle className="mt-0.5 size-4 shrink-0 text-destructive" aria-hidden />
                        <ul className="grid gap-1">
                            {asRequest && <li className="font-medium">{t('If an owner approves:')}</li>}
                            <li>{t('The ticket for :name stops working at the gate straight away, including printed copies.', { name: chosen?.holder ?? t('this holder') })}</li>
                            <li>{t('Its place goes back on sale.')}</li>
                            <li>{refundsOn ? t('No money is refunded. Use Refund on this order if the buyer should get money back.') : t('No money is refunded.')}</li>
                            <li>{asRequest ? t('If an owner approves, the deletion and your reason are kept in Deleted tickets for good.') : t('The deletion and your reason are kept in Deleted tickets for good.')}</li>
                        </ul>
                    </div>

                    <Field label={t('Why are you deleting this ticket?')} htmlFor="delete-reason" error={form.errors.reason}>
                        <textarea
                            id="delete-reason"
                            required
                            minLength={3}
                            maxLength={500}
                            rows={3}
                            placeholder={t('For example: duplicate entry, or guest cancelled')}
                            value={form.data.reason}
                            onChange={(e) => form.setData('reason', e.target.value)}
                            className="w-full rounded-lg border border-input bg-background px-3.5 py-2.5 text-base outline-none focus-visible:border-ring focus-visible:ring-3 focus-visible:ring-ring/25 sm:text-sm"
                        />
                    </Field>

                    <div className="flex flex-wrap justify-end gap-2">
                        <Button type="button" variant="outline" onClick={onClose}>
                            {t('Keep ticket')}
                        </Button>
                        <Button type="submit" variant="destructive" disabled={form.processing || !chosen || form.data.reason.trim().length < 3}>
                            {asRequest ? (
                                <>
                                    <Send /> {t('Send request')}
                                </>
                            ) : (
                                <>
                                    <Trash2 /> {t('Delete ticket')}
                                </>
                            )}
                        </Button>
                    </div>
                </form>
            </DialogContent>
        </Dialog>
    );
}
