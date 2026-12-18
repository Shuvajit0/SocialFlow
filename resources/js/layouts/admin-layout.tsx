import { Link, usePage } from '@inertiajs/react';
import AppLogoIcon from '@/components/app-logo-icon';
import type { ReactNode } from 'react';
import { cn } from '@/lib/utils';
import { dashboard } from '@/routes';
import { auditLog, dashboard as adminDashboard } from '@/routes/admin';
import { index as usersIndex } from '@/routes/admin/users';
import { index as workspacesIndex } from '@/routes/admin/workspaces';

const NAV = [
    { title: 'Dashboard', href: adminDashboard.url(), exact: true },
    { title: 'Users', href: usersIndex.url(), exact: false },
    { title: 'Workspaces', href: workspacesIndex.url(), exact: false },
    { title: 'Audit log', href: auditLog.url(), exact: false },
];

/**
 * The super-admin panel's own layout: no workspace switcher, no bell, a red
 * "internal" header so it is never mistaken for the customer app.
 */
export default function AdminLayout({ children }: { children: ReactNode }) {
    const { url, props } = usePage();
    const path = url.split('?')[0];

    return (
        <div className="min-h-screen bg-background">
            <header className="border-b-4 border-red-600 bg-neutral-950 text-white">
                <div className="mx-auto flex max-w-7xl flex-wrap items-center gap-6 px-4 py-3">
                    <span className="flex items-center gap-2 font-semibold">
                        <span className="flex size-7 items-center justify-center rounded-md bg-white text-neutral-950">
                            <AppLogoIcon className="size-7" />
                        </span>
                        <span className="rounded bg-red-600 px-2 py-0.5 text-xs tracking-wide uppercase">
                            Internal
                        </span>
                        SocialFlow admin
                    </span>
                    <nav className="flex flex-wrap gap-1 text-sm">
                        {NAV.map((item) => {
                            const active = item.exact
                                ? path === item.href
                                : path.startsWith(item.href);

                            return (
                                <Link
                                    key={item.href}
                                    href={item.href}
                                    className={cn(
                                        'rounded px-3 py-1.5 hover:bg-white/10',
                                        active && 'bg-white/15 font-medium',
                                    )}
                                >
                                    {item.title}
                                </Link>
                            );
                        })}
                        <a
                            href="/horizon"
                            className="rounded px-3 py-1.5 hover:bg-white/10"
                        >
                            Horizon ↗
                        </a>
                    </nav>
                    <span className="ml-auto flex items-center gap-3 text-xs text-white/70">
                        {props.auth.user.email}
                        <Link
                            href={dashboard.url()}
                            className="rounded border border-white/30 px-2 py-1 text-white hover:bg-white/10"
                        >
                            Back to app
                        </Link>
                    </span>
                </div>
            </header>
            <main className="mx-auto w-full max-w-7xl p-4">{children}</main>
        </div>
    );
}
