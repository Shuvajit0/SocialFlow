export type Paginated<T> = {
    data: T[];
    current_page: number;
    last_page: number;
    total: number;
    prev_page_url: string | null;
    next_page_url: string | null;
};

export type AdminAuditEntry = {
    id: number;
    admin_email: string;
    action: string;
    subject_type: string | null;
    subject_id: number | null;
    subject_label: string | null;
    reason: string;
    metadata: Record<string, unknown> | null;
    ip: string | null;
    created_at: string;
};

export type AdminUserSummary = {
    id: number;
    name: string;
    email: string;
    email_verified: boolean;
    two_factor: boolean;
    last_login_at: string | null;
    suspended_at: string | null;
    created_at: string | null;
    workspaces_count?: number;
};

export type ImpersonationState = {
    name: string;
    email: string;
    endsAt: string | null;
    writeMode: boolean;
};
