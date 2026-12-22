/**
 * Browser error tracking and web vitals (FRONTEND.md, "Keeping it fast").
 *
 * Turned on by the server: app.blade.php adds the `sentry-*` meta tags only
 * when SENTRY_BROWSER_DSN is set. The SDK is loaded in its own chunk once the
 * browser is idle, so it never counts towards a page's first-load budget.
 */
function meta(name: string): string | undefined {
    return (
        document.querySelector<HTMLMetaElement>(`meta[name="${name}"]`)
            ?.content || undefined
    );
}

export function startErrorTracking(): void {
    const dsn = meta('sentry-dsn');

    if (!dsn) {
        return;
    }

    const load = (): void => {
        void import('./error-tracking-sdk').then((Sentry) => {
            Sentry.init({
                dsn,
                environment: meta('sentry-environment'),
                release: meta('sentry-release'),
                integrations: [Sentry.browserTracingIntegration()],
                tracesSampleRate: Number(
                    meta('sentry-traces-sample-rate') ?? 0.1,
                ),
            });
        });
    };

    if ('requestIdleCallback' in window) {
        window.requestIdleCallback(load, { timeout: 5000 });
    } else {
        setTimeout(load, 2000);
    }
}
