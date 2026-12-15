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
            auth: Auth;
            sidebarOpen: boolean;
            currentWorkspace: CurrentWorkspace | null;
            workspaces: WorkspaceSummary[];
            /** Posts waiting for approval; null when the user can't approve. */
            pendingApprovals: number | null;
            /** The bell's initial state; null for guests. */
            notifications: SharedNotifications | null;
            [key: string]: unknown;
        };
    }
}
