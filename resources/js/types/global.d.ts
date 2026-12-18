import type { ImpersonationState } from '@/types/admin';
import type { Auth, CurrentWorkspace, WorkspaceSummary } from '@/types/auth';
import type { SharedNotifications } from '@/types/notifications';

declare module 'react' {
    interface InputHTMLAttributes<T> {
        passwordrules?: string;
    }
}

declare module '@inertiajs/core' {
    export interface InertiaConfig {
        sharedPageProps: {
            name: string;
            /** config('app.support_email'); null hides it in the footer. */
            supportEmail: string | null;
            /** UI locale (App\\Http\\Middleware\\SetLocale). */
            locale: string;
            /** UI strings keyed by their English text; {} for English. */
            translations: Record<string, string>;
            auth: Auth;
            sidebarOpen: boolean;
            currentWorkspace: CurrentWorkspace | null;
            workspaces: WorkspaceSummary[];
            /** Posts waiting for approval; null when the user can't approve. */
            pendingApprovals: number | null;
            /** The bell's initial state; null for guests. */
            notifications: SharedNotifications | null;
            /** A super admin is viewing the app as this user (red banner). */
            impersonation: ImpersonationState | null;
            /** The current workspace was suspended by SocialFlow. */
            workspaceSuspended: boolean;
            [key: string]: unknown;
        };
    }
}
