import { useEffect, useState } from 'react';
import { useTrans } from '@/hooks/use-trans';

/**
 * "Resend code" link with a 60-second cooldown matching the server limit.
 */
export function ResendButton({ onResend, disabled }: { onResend: () => void; disabled?: boolean }) {
    const { t } = useTrans();
    const [seconds, setSeconds] = useState(60);

    useEffect(() => {
        if (seconds <= 0) {
            return;
        }

        const timer = window.setTimeout(() => setSeconds((value) => value - 1), 1000);

        return () => window.clearTimeout(timer);
    }, [seconds]);

    return (
        <button
            type="button"
            disabled={disabled || seconds > 0}
            onClick={() => {
                onResend();
                setSeconds(60);
            }}
            className="text-sm font-semibold text-primary hover:underline disabled:cursor-not-allowed disabled:text-muted-foreground disabled:no-underline"
        >
            {seconds > 0 ? t('Resend code in :seconds s', { seconds }) : t('Resend code')}
        </button>
    );
}
