export type NotificationItem = {
    id: string;
    type: string | null;
    title: string;
    body: string;
    workspace_id: number | null;
    workspace_name: string;
    read: boolean;
    created_at: string | null;
};

export type NotificationSummary = {
    unread: number;
    recent: NotificationItem[];
};

/** Shared Inertia prop `notifications` (initial bell state). */
export type SharedNotifications = NotificationSummary & {
    pollSeconds: number;
    /** Server broadcasts through Reverb. */
    realtime: boolean;
};
