import { usePage } from '@inertiajs/react';

import { AppLogoMark } from '@/components/app-logo-icon';

export default function AppLogo() {
    const { name } = usePage().props;

    return (
        <>
            {/* The mark carries its own colours: the sidebar-primary tokens
                are near-white on near-white in dark mode. */}
            <AppLogoMark className="size-8 shrink-0" />
            <div className="ml-1 grid flex-1 text-left text-sm">
                <span className="mb-0.5 truncate leading-tight font-semibold">
                    {name}
                </span>
            </div>
        </>
    );
}
