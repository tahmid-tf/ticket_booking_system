import type { ReactNode } from 'react';
import { useState } from 'react';
import { Button } from '@/components/ui/button';
import { Dialog, DialogContent } from '@/components/ui/overlay';
import { useTrans } from '@/hooks/use-trans';

interface Confirmation {
    title: string;
    description?: string;
    /** The button that goes ahead, such as "Yes, delete draft". */
    action: ReactNode;
    /** The button that backs out. "Cancel" unless given. */
    dismiss?: string;
    destructive?: boolean;
    /** Spread the given options into the Inertia visit: the dialog stays open until it finishes. */
    visit?: (options: { preserveScroll: true; onStart: () => void; onFinish: () => void }) => void;
    /** For actions that do not call the server. The dialog closes straight away. */
    run?: () => void;
}

/**
 * Ask before doing something, in place of the browser's own popup. Render
 * `confirmation` once on the page and call `confirm` from the button.
 */
export function useConfirm() {
    const { t } = useTrans();
    const [request, setRequest] = useState<Confirmation | null>(null);
    const [open, setOpen] = useState(false);
    const [processing, setProcessing] = useState(false);

    const confirm = (next: Confirmation) => {
        setRequest(next);
        setOpen(true);
    };

    /**
     * Keep the dialog open while an Inertia visit runs. For a local action, close it first
     * so the action can open another dialog.
     */
    const accept = () => {
        if (request?.visit) {
            request.visit({
                preserveScroll: true,
                onStart: () => setProcessing(true),
                onFinish: () => {
                    setProcessing(false);
                    setOpen(false);
                },
            });

            return;
        }

        setOpen(false);
        request?.run?.();
    };

    const confirmation = (
        <Dialog open={open} onOpenChange={(next) => !processing && setOpen(next)}>
            {request && (
                <DialogContent title={request.title} description={request.description}>
                    <div className="grid gap-2 sm:flex sm:justify-end">
                        <Button variant="outline" onClick={() => setOpen(false)} disabled={processing}>
                            {request.dismiss ?? t('Cancel')}
                        </Button>
                        <Button variant={request.destructive ? 'destructive' : 'default'} onClick={accept} disabled={processing}>
                            {request.action}
                        </Button>
                    </div>
                </DialogContent>
            )}
        </Dialog>
    );

    return { confirm, confirmation };
}
