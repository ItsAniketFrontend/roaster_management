import { Link, usePage } from '@inertiajs/react';
import { CalendarDays, Inbox, LogOut } from 'lucide-react';
import type { ReactNode } from 'react';
import AppLogoIcon from '@/components/app-logo-icon';
import { cn } from '@/lib/utils';
import { logout } from '@/routes';
import app from '@/routes/app';

/**
 * The employee app (PWA): phone-first, bottom navigation with 44px+ targets,
 * no sidebar, so its pages stay inside the smaller PWA budget.
 */
export default function EmployeeLayout({ children }: { children: ReactNode }) {
    const { url } = usePage();
    const tabs = [
        {
            title: 'My shifts',
            href: app.home.url(),
            icon: CalendarDays,
            active: url === '/app' || url.startsWith('/app?'),
        },
        {
            title: 'Requests',
            href: app.requests.url(),
            icon: Inbox,
            active: url.startsWith('/app/requests'),
        },
    ];

    return (
        <div className="mx-auto flex min-h-svh w-full max-w-md flex-col bg-background">
            <header className="flex items-center justify-between px-4 pt-4">
                <span className="flex items-center gap-2 font-semibold">
                    <AppLogoIcon className="size-7" /> ShiftGrid
                </span>
                <Link
                    href={logout()}
                    as="button"
                    className="flex min-h-11 items-center gap-1.5 rounded-md px-3 text-sm text-muted-foreground hover:bg-secondary"
                >
                    <LogOut className="size-4" /> Log out
                </Link>
            </header>
            <main className="flex-1 px-4 pt-2 pb-24">{children}</main>
            <nav
                aria-label="Employee app"
                className="fixed inset-x-0 bottom-0 z-10 mx-auto flex max-w-md border-t bg-card pb-[env(safe-area-inset-bottom)]"
            >
                {tabs.map((tab) => (
                    <Link
                        key={tab.title}
                        href={tab.href}
                        prefetch
                        aria-current={tab.active ? 'page' : undefined}
                        className={cn(
                            'flex min-h-14 flex-1 flex-col items-center justify-center gap-0.5 text-xs',
                            tab.active
                                ? 'font-medium text-primary'
                                : 'text-muted-foreground',
                        )}
                    >
                        <tab.icon className="size-5" />
                        {tab.title}
                    </Link>
                ))}
            </nav>
        </div>
    );
}
