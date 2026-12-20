import { useEffect, useRef } from 'react';
import { useTrans } from '@/hooks/use-trans';

type TurnstileApi = {
    render: (element: HTMLElement, options: Record<string, unknown>) => string;
    remove: (widgetId: string) => void;
};

declare global {
    interface Window {
        turnstile?: TurnstileApi;
    }
}

const SCRIPT_SRC = 'https://challenges.cloudflare.com/turnstile/v0/api.js?render=explicit';
let scriptPromise: Promise<TurnstileApi> | null = null;

/**
 * Share one script download across widgets. If the download fails, clear the saved promise
 * so another attempt can try again.
 */
function loadTurnstile(): Promise<TurnstileApi> {
    scriptPromise ??= new Promise((resolve, reject) => {
        if (window.turnstile) {
            resolve(window.turnstile);

            return;
        }

        const script = document.createElement('script');
        script.src = SCRIPT_SRC;
        script.async = true;
        script.defer = true;
        script.onload = () => (window.turnstile ? resolve(window.turnstile) : reject(new Error('Turnstile failed to load')));
        script.onerror = () => {
            scriptPromise = null;
            reject(new Error('Turnstile failed to load'));
        };
        document.head.appendChild(script);
    });

    return scriptPromise;
}

/**
 * Cloudflare Turnstile bot check. Cloudflare's script is loaded only on pages
 * that show this widget, and only when a site key is configured.
 */
export function TurnstileWidget({ siteKey, onToken }: { siteKey: string; onToken: (token: string | null) => void }) {
    const { locale } = useTrans();
    const container = useRef<HTMLDivElement>(null);
    const callback = useRef(onToken);
    callback.current = onToken;

    useEffect(() => {
        let widgetId: string | null = null;
        let cancelled = false;

        loadTurnstile()
            .then((turnstile) => {
                if (cancelled || !container.current) {
                    return;
                }

                widgetId = turnstile.render(container.current, {
                    sitekey: siteKey,
                    language: locale,
                    appearance: 'interaction-only',
                    callback: (token: string) => callback.current(token),
                    'expired-callback': () => callback.current(null),
                    'error-callback': () => callback.current(null),
                });
            })
            .catch(() => callback.current(null));

        return () => {
            cancelled = true;

            if (widgetId && window.turnstile) {
                window.turnstile.remove(widgetId);
            }
        };
    }, [siteKey, locale]);

    return <div ref={container} className="min-h-0" />;
}
