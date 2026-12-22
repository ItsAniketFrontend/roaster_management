// Only what error-tracking.ts uses, so the rest of the Sentry SDK (session
// replay, feedback widget, ...) is left out of the lazily loaded chunk.
export { browserTracingIntegration, init } from '@sentry/react';
