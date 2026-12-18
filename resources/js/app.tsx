import { createInertiaApp } from '@inertiajs/react';
import type { ResolvedComponent } from '@inertiajs/react';
import { Toaster } from '@/components/ui/sonner';
import { TooltipProvider } from '@/components/ui/tooltip';
import { initializeTheme } from '@/hooks/use-appearance';
import { watchForCjk } from '@/lib/cjk-fonts';
import { lazyLayout } from '@/lib/lazy-layout';

// Loaded on demand: the public pages (landing, pricing, legal) stay light.
const AppLayout = lazyLayout(() => import('@/layouts/app-layout'));
const AuthLayout = lazyLayout(() => import('@/layouts/auth-layout'));
const AdminLayout = lazyLayout(() => import('@/layouts/admin-layout'));
const SettingsLayout = lazyLayout(() => import('@/layouts/settings/layout'));

const appName = import.meta.env.VITE_APP_NAME || 'SocialFlow';

/**
 * Which layouts wrap a page. Keep in step with App\Support\PageLayouts,
 * which adds a modulepreload link for them on the first page load.
 */
function layoutsFor(name: string) {
    switch (true) {
        case name === 'welcome':
        case name === 'pricing':
        case name.startsWith('legal/'):
            return [];
        case name.startsWith('auth/'):
        case name.startsWith('invitations/'):
            return [AuthLayout];
        case name.startsWith('admin/'):
            return [AdminLayout];
        case name.startsWith('settings/'):
            return [AppLayout, SettingsLayout];
        default:
            return [AppLayout];
    }
}

const pages = import.meta.glob<{ default: ResolvedComponent }>(
    './pages/**/*.tsx',
);

void createInertiaApp({
    title: (title) => (title ? `${title} - ${appName}` : appName),
    // A page resolves together with its layout (fetched in parallel),
    // so no visit, first load or later, renders an empty frame while
    // the layout chunk downloads.
    resolve: async (name) => {
        const load = pages[`./pages/${name}.tsx`];

        if (!load) {
            throw new Error(`Page not found: ${name}`);
        }

        const [module] = await Promise.all([
            load(),
            ...layoutsFor(name).map((layout) => layout.preload()),
        ]);

        return module.default;
    },
    layout: (name) => {
        const layouts = layoutsFor(name);

        if (layouts.length === 0) {
            return null;
        }

        return layouts.length === 1 ? layouts[0] : layouts;
    },
    strictMode: true,
    withApp(app) {
        return (
            <TooltipProvider delayDuration={0}>
                {app}
                <Toaster />
            </TooltipProvider>
        );
    },
    progress: {
        color: '#4B5563',
    },
});

// This will set light / dark mode on load...
initializeTheme();

// CJK fonts: a lazy chunk, loaded only when a page shows CJK text.
watchForCjk();
