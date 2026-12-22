import { usePage } from '@inertiajs/react';

import AppLogoIcon from '@/components/app-logo-icon';

export default function AppLogo() {
    const { name } = usePage().props;

    return (
        <>
            {/* Wrapped: the sidebar button shrinks direct <svg> children to 16px */}
            <span className="flex size-8 shrink-0 items-center justify-center">
                <AppLogoIcon className="size-8" />
            </span>
            <div className="ml-1 grid flex-1 text-left">
                <span className="truncate text-lg leading-tight font-extrabold tracking-tight">
                    {name}
                </span>
            </div>
        </>
    );
}
