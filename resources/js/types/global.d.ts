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
            [key: string]: unknown;
        };
    }
}
