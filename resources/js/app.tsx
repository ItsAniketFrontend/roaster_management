import { createInertiaApp } from '@inertiajs/react';
import { lazy, Suspense } from 'react';
import { Toaster } from '@/components/ui/sonner';
import { initializeTheme } from '@/hooks/use-appearance';
import AuthLayout from '@/layouts/auth-layout';
import EmployeeLayout from '@/layouts/employee-layout';
import { startErrorTracking } from '@/lib/error-tracking';

const appName = import.meta.env.VITE_APP_NAME || 'ShiftGrid';

// The admin layouts (sidebar, menus, tooltips) are their own chunks, so the
// employee app at /app never downloads them (FRONTEND.md, PWA budget). Outside
// /app the download starts now, alongside the page's chunk, not after it.
const loadAppLayout = () => import('@/layouts/app-layout');
const loadSettingsLayout = () => import('@/layouts/settings/layout');
const AppLayout = lazy(loadAppLayout);
const SettingsLayout = lazy(loadSettingsLayout);

if (!window.location.pathname.startsWith('/app')) {
    void loadAppLayout();

    if (window.location.pathname.startsWith('/settings')) {
        void loadSettingsLayout();
    }
}

void createInertiaApp({
    title: (title) => (title ? `${title} - ${appName}` : appName),
    layout: (name) => {
        switch (true) {
            case name.startsWith('auth/'):
                return AuthLayout;
            case name.startsWith('app/'):
                return EmployeeLayout;
            case name.startsWith('settings/'):
                return [AppLayout, SettingsLayout];
            default:
                return AppLayout;
        }
    },
    strictMode: true,
    withApp(app) {
        return (
            <>
                <Suspense fallback={null}>{app}</Suspense>
                <Toaster />
            </>
        );
    },
    progress: {
        color: '#2639e0',
    },
});

// This will set light / dark mode on load...
initializeTheme();

startErrorTracking();
