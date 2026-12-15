export type PostStatus =
    | 'draft'
    | 'pending_approval'
    | 'approved'
    | 'scheduled'
    | 'publishing'
    | 'published'
    | 'partially_published'
    | 'failed';

export type TargetStatus =
    | 'pending'
    | 'queued'
    | 'publishing'
    | 'published'
    | 'failed'
    | 'unknown';

export type ProviderLimits = {
    max_characters: number;
    posts_per_24h: number | null;
    requires_media: boolean;
    max_media: number;
    max_video_duration_seconds: number | null;
    max_video_size_bytes: number | null;
    allows_mixed_media: boolean;
    max_videos: number;
    length_counter: 'code_points' | 'x_weighted';
};

export type ComposerChannel = {
    id: number;
    provider: string;
    platform: string;
    name: string;
    avatar: string | null;
    status: 'active' | 'needs_reconnect' | 'disconnected';
    limits: ProviderLimits;
};

export type ComposerMedia = {
    id: number;
    name: string;
    type: 'image' | 'video';
    size: number;
    width: number | null;
    height: number | null;
    duration: number | null;
    status: 'pending' | 'processing' | 'ready' | 'skipped' | 'failed';
    url: string | null;
    thumb_url: string | null;
    expires_at: string | null;
    removed: boolean;
};

export type ComposerPost = {
    id: number;
    content: string;
    status: PostStatus;
    scheduled_local: string | null;
    timezone: string;
    editable: boolean;
    channel_ids: number[];
    overrides: Record<string, string>;
    targets: {
        channel_id: number;
        status: TargetStatus;
        error: string | null;
        url: string | null;
    }[];
    media: ComposerMedia[];
};

export type CalendarPost = {
    id: number;
    excerpt: string;
    status: PostStatus;
    local_date: string;
    local_time: string;
    draggable: boolean;
    group_uuid: string | null;
    channels: {
        id: number;
        provider: string;
        name: string;
        avatar: string | null;
    }[];
};
