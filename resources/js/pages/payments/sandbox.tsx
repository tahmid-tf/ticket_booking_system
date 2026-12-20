import { Head, router } from '@inertiajs/react';
import { FlaskConical } from 'lucide-react';
import { useState } from 'react';
import { Button } from '@/components/ui/button';
import { Card } from '@/components/ui/primitives';
import { useTrans } from '@/hooks/use-trans';
import { formatMoney } from '@/lib/money';

interface SandboxProps {
    reference: string;
    gateway: string;
    amount: number;
    description: string;
    status: string;
}

const GATEWAY_NAMES: Record<string, string> = { bkash: 'bKash', eps: 'EPS', stripe: 'Card' };

/**
 * Simulate a gateway payment or cancellation and return the result to the checkout flow.
 */
export default function SandboxCheckout({ reference, gateway, amount, description, status }: SandboxProps) {
    const { t, locale } = useTrans();
    const [busy, setBusy] = useState(false);

    const complete = (outcome: 'pay' | 'cancel') => router.post(route('payments.sandbox.complete', reference), { outcome }, { onStart: () => setBusy(true), onFinish: () => setBusy(false) });

    return (
        <main className="grid min-h-dvh place-items-center bg-muted/40 p-4">
            <Head title={t('Test checkout')} />
            <Card className="w-full max-w-sm p-6 text-center">
                <span className="mx-auto grid size-12 place-items-center rounded-full bg-warning/20">
                    <FlaskConical className="size-6" aria-hidden />
                </span>
                <p className="mt-4 text-sm font-semibold tracking-wide text-muted-foreground uppercase">{t(':gateway test checkout', { gateway: t(GATEWAY_NAMES[gateway] ?? gateway) })}</p>
                <p className="mt-2 text-3xl font-bold tabular-nums">{formatMoney(amount, { locale, decimals: true })}</p>
                <p className="mt-1 text-sm text-muted-foreground">{description}</p>

                {status === 'initiated' ? (
                    <div className="mt-6 grid gap-2">
                        <Button onClick={() => complete('pay')} disabled={busy}>
                            {t('Simulate successful payment')}
                        </Button>
                        <Button variant="outline" onClick={() => complete('cancel')} disabled={busy}>
                            {t('Simulate cancelled payment')}
                        </Button>
                    </div>
                ) : (
                    <p className="mt-6 text-sm">{t('This checkout is already finished.')}</p>
                )}
                <p className="mt-5 text-xs text-muted-foreground">{t('Only available in local and test environments. No real money moves.')}</p>
            </Card>
        </main>
    );
}
