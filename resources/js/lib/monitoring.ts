const REDACTED = '[redacted]';

/** Emails, Bangladeshi mobile numbers, signed ticket codes and 12-digit barcodes. */
const PATTERNS = [
    /[A-Z0-9._%+-]+@[A-Z0-9.-]+\.[A-Z]{2,}/gi,
    /(?:\+?88)?01[3-9]\d{8}\b/g,
    /\bT[12]\.[0-9A-Z]{26}(?:\.\d+)?\.[0-9a-f]{8,}\b/gi,
    /\b\d{12}\b/g,
];

export function scrubText(text: string): string {
    return PATTERNS.reduce((value, pattern) => value.replace(pattern, REDACTED), text);
}

/**
 * Starts browser error reporting when the build has a Sentry DSN. The SDK is
 * loaded on demand, so builds without one ship none of it.
 */
export function startErrorReporting(): void {
    const dsn = import.meta.env.VITE_SENTRY_DSN as string | undefined;

    if (!dsn || typeof window === 'undefined') {
        return;
    }

    void import('@sentry/react').then((Sentry) => {
        Sentry.init({
            dsn,
            environment: import.meta.env.MODE,
            release: import.meta.env.VITE_SENTRY_RELEASE as string | undefined,
            tracesSampleRate: Number(import.meta.env.VITE_SENTRY_TRACES_SAMPLE_RATE ?? 0),
            beforeSend(event) {
                delete event.user;

                if (event.message) {
                    event.message = scrubText(event.message);
                }

                event.exception?.values?.forEach((exception) => {
                    if (exception.value) {
                        exception.value = scrubText(exception.value);
                    }
                });

                if (event.request?.url) {
                    event.request.url = scrubText(event.request.url);
                }

                return event;
            },
            beforeBreadcrumb(breadcrumb) {
                if (breadcrumb.message) {
                    breadcrumb.message = scrubText(breadcrumb.message);
                }

                if (typeof breadcrumb.data?.url === 'string') {
                    breadcrumb.data.url = scrubText(breadcrumb.data.url);
                }

                return breadcrumb;
            },
        });
    });
}
