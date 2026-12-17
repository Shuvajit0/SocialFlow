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
    avatar_url: string | null;
    status: 'active' | 'needs_reconnect' | 'disconnected';
    /** Beyond the plan's channel limit: no new posts until unlocked. */
    locked: boolean;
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
        avatar_url: string | null;
    }[];
};

export type ThreadEntry = {
    key: string;
    type: 'comment' | 'approval';
    user: string;
    body: string | null;
    internal: boolean;
    action: 'submitted' | 'approved' | 'rejected' | null;
    at: string | null;
};

/** A post as a reviewer sees it (post page, Needs approval page). */
export type ReviewPost = {
    id: number;
    content: string;
    status: PostStatus;
    /** Echo back as post_version on approve / reject (stale-review guard). */
    version: string;
    scheduled_at: string | null;
    scheduled_local: string | null;
    /** "Y-m-d\TH:i" in the post's timezone, for the new-time input. */
    scheduled_input: string | null;
    is_past: boolean;
    timezone: string;
    author: string | null;
    /** Drafted by the AI agent (source = agent). */
    by_agent: boolean;
    agent_run_id: number | null;
    targets: {
        channel: ComposerChannel;
        text: string;
        status: TargetStatus;
        url: string | null;
    }[];
    media: ComposerMedia[];
    can_decide: boolean;
    /** Why a reviewer can't decide (for example their own submission). */
    decide_blocked_reason: string | null;
};

export type AiCredits = {
    /** Never negative. */
    remaining: number;
    limit: number;
    used: number;
    resets_at: string;
    image_remaining: number;
    image_limit: number;
};

/** The composer's `ai` prop (App\Http\Presenters\AiPresenter::composer). */
export type ComposerAi = {
    enabled: boolean;
    can_use: boolean;
    credits: AiCredits;
    /** Null unless the user is the billing owner (only they can upgrade). */
    upgrade_url: string | null;
    message: string | null;
};
