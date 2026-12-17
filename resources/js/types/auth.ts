export type User = {
    id: number;
    name: string;
    email: string;
    avatar?: string;
    email_verified_at: string | null;
    two_factor_enabled?: boolean;
    created_at: string;
    updated_at: string;
    [key: string]: unknown;
};

export type WorkspaceRole =
    | 'owner'
    | 'admin'
    | 'editor'
    | 'approver'
    | 'client';

export type WorkspaceSummary = {
    id: number;
    name: string;
    role: WorkspaceRole;
};

export type CurrentWorkspace = {
    id: number;
    name: string;
    slug: string;
    role: WorkspaceRole | null;
    can: {
        editContent: boolean;
        approvePosts: boolean;
        manageSettings: boolean;
        viewWorkspaceTools: boolean;
        useAgent: boolean;
        manageBilling: boolean;
    };
};

export type Auth = {
    user: User;
};

export type Passkey = {
    id: number;
    name: string;
    authenticator: string | null;
    created_at_diff: string;
    last_used_at_diff: string | null;
};

export type TwoFactorSetupData = {
    svg: string;
    url: string;
};

export type TwoFactorSecretKey = {
    secretKey: string;
};
