import type { ScanResult } from '@/components/organizer/check-in-scanner';
import { Badge } from '@/components/ui/primitives';
import { useTrans } from '@/hooks/use-trans';

type Variant = 'default' | 'secondary' | 'outline' | 'success' | 'warning' | 'destructive' | 'accent';

export function OrderStatusBadge({ status }: { status: string }) {
    const { t } = useTrans();
    const map: Record<string, [string, Variant]> = {
        paid: [t('Paid'), 'success'],
        partially_refunded: [t('Partly refunded'), 'warning'],
        refunded: [t('Refunded'), 'secondary'],
        pending: [t('Pending'), 'outline'],
        failed: [t('Failed'), 'destructive'],
        cancelled: [t('Cancelled'), 'secondary'],
    };
    const [label, variant] = map[status] ?? [status, 'outline'];

    return <Badge variant={variant}>{label}</Badge>;
}

/**
 * Show a confirmed check-in as used even when the supplied ticket status still says
 * valid.
 */
export function TicketStatusBadge({ status, checkedIn }: { status: string; checkedIn?: boolean }) {
    const { t } = useTrans();
    const map: Record<string, [string, Variant]> = {
        valid: [t('Valid'), 'outline'],
        used: [t('Checked in'), 'success'],
        void: [t('Void'), 'secondary'],
        transferred: [t('Transferred'), 'secondary'],
    };
    const [label, variant] = map[checkedIn ? 'used' : status] ?? [status, 'outline'];

    return <Badge variant={variant}>{label}</Badge>;
}

export function ScanResultBadge({ result }: { result: ScanResult }) {
    const { t } = useTrans();
    const map: Record<ScanResult, [string, Variant]> = {
        valid: [t('Checked in'), 'success'],
        already_used: [t('Already checked in'), 'warning'],
        invalid: [t('Not a valid ticket'), 'destructive'],
        wrong_event: [t('Wrong event'), 'destructive'],
        expired: [t('Code expired'), 'destructive'],
        void: [t('Ticket cancelled'), 'destructive'],
        event_ended: [t('Event has ended'), 'secondary'],
    };
    const [label, variant] = map[result];

    return <Badge variant={variant}>{label}</Badge>;
}

/** Settlements, payouts and refunds share these words. */
export function MoneyStatusBadge({ status }: { status: string }) {
    const { t } = useTrans();
    const map: Record<string, [string, Variant]> = {
        pending: [t('Pending'), 'outline'],
        processing: [t('Processing'), 'warning'],
        approved: [t('Approved'), 'accent'],
        on_hold: [t('On hold'), 'warning'],
        paid: [t('Paid'), 'success'],
        initiated: [t('Pending'), 'outline'],
        succeeded: [t('Completed'), 'success'],
        refunded: [t('Refunded'), 'secondary'],
        cancelled: [t('Cancelled'), 'secondary'],
        failed: [t('Failed'), 'destructive'],
        rejected: [t('Rejected'), 'destructive'],
        queued: [t('Sending'), 'warning'],
        sent: [t('Sent'), 'success'],
    };
    const [label, variant] = map[status] ?? [status, 'outline'];

    return <Badge variant={variant}>{label}</Badge>;
}

/** Marks an order an organizer added by hand, and who added it. */
export function CustomEntryLabel({ by }: { by: string | null }) {
    const { t } = useTrans();

    return (
        <span className="inline-flex flex-wrap items-center gap-1.5">
            <Badge variant="accent">{t('Custom entry')}</Badge>
            <span className="text-xs text-muted-foreground">{by ? t('by :name', { name: by }) : t('by a removed team member')}</span>
        </span>
    );
}
