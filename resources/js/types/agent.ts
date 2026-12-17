/** App\Http\Presenters\AgentRunPresenter::summary */
export type AgentRunSummary = {
    id: number;
    goal: string;
    requested_posts: number;
    status:
        | 'queued'
        | 'running'
        | 'completed'
        | 'failed'
        | 'paused'
        | 'cancelled';
    status_label: string;
    active: boolean;
    stop_reason: string | null;
    stop_message: string | null;
    drafts_count: number;
    steps_count: number;
    credits_used: number;
    reserved_credits: number;
    tokens: number;
    token_budget: number;
    user: string | null;
    created_at: string | null;
    finished_at: string | null;
    url: string;
};

export type AgentStep = {
    id: number;
    sequence: number;
    tool: string;
    label: string;
    status: 'ok' | 'refused' | 'error';
    input: Record<string, unknown> | null;
    output: Record<string, unknown> | null;
    pruned: boolean;
    duration_ms: number;
    created_at: string | null;
};

export type AgentDraft = {
    id: number;
    excerpt: string;
    status: string;
    scheduled_at: string | null;
    channels: { id: number; name: string | null; provider: string | null }[];
    url: string;
};

/** App\Http\Presenters\AgentRunPresenter::detail */
export type AgentRunDetail = AgentRunSummary & {
    steps: AgentStep[];
    drafts: AgentDraft[];
};

export type AgentPageState = {
    enabled: boolean;
    upgrade_message: string | null;
    /** Null unless the user is the billing owner (only they can upgrade). */
    upgrade_url: string | null;
    paused: boolean;
    globally_disabled: boolean;
    disabled_message: string | null;
    daily_cap: number;
    posts_today: number;
    default_posts: number;
    goal_max: number;
    can_manage: boolean;
    token_budget: number;
};
