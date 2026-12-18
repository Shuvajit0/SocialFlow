<?php

namespace App\Support;

/**
 * The layout files that wrap an Inertia page (resources/js/app.tsx,
 * layoutsFor()). app.blade.php passes them to @vite on the first page load,
 * so the browser fetches the layout chunk alongside the page instead of
 * after it. Public pages (landing, pricing, legal) have none: they never
 * download the app shell.
 */
final class PageLayouts
{
    /**
     * @return array<int, string> paths relative to the project root
     */
    public static function for(string $component): array
    {
        return match (true) {
            $component === 'welcome', $component === 'pricing', str_starts_with($component, 'legal/') => [],
            str_starts_with($component, 'auth/'), str_starts_with($component, 'invitations/') => ['resources/js/layouts/auth-layout.tsx'],
            str_starts_with($component, 'admin/') => ['resources/js/layouts/admin-layout.tsx'],
            str_starts_with($component, 'settings/') => ['resources/js/layouts/app-layout.tsx', 'resources/js/layouts/settings/layout.tsx'],
            default => ['resources/js/layouts/app-layout.tsx'],
        };
    }
}
