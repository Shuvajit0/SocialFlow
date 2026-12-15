import type { Auth, CurrentWorkspace, WorkspaceSummary } from '@/types/auth';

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
            [key: string]: unknown;
        };
    }
}
