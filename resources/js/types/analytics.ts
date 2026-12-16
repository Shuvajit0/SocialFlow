/** Props of the dashboard page (App\Http\Controllers\DashboardController). */

export type Kpi = {
    value: number | null;
    previous: number | null;
    /** Null when there is nothing to compare with. */
    change: number | null;
    /** "percent": relative change; "pp": percentage points (engagement rate). */
    change_unit: 'percent' | 'pp';
};

export type SeriesPoint = {
    /** Local date "YYYY-MM-DD" in the user's timezone. */
    date: string;
    posts: number;
    reach: number;
    impressions: number;
    /** Fraction (0.035 = 3.5%); null on days without reach. */
    engagement_rate: number | null;
};

export type TopPost = {
    id: number;
    post_id: number;
    excerpt: string;
    platform: string;
    platform_label: string;
    channel_name: string;
    published_at: string | null;
    reach: number;
    impressions: number;
    engagements: number;
    engagement_rate: number;
    url: string | null;
};

export type PlatformRow = {
    platform: string;
    label: string;
    posts: number;
    reach: number;
    impressions: number;
    engagement_rate: number | null;
};

export type Analytics = {
    range: {
        days: number;
        timezone: string;
        start: string;
        end: string;
        previous_start: string;
        previous_end: string;
    };
    kpis: {
        reach: Kpi;
        impressions: Kpi;
        engagement_rate: Kpi;
        follower_growth: Kpi;
    };
    posts: number;
    series: SeriesPoint[];
    top_posts: TopPost[];
    platforms: PlatformRow[];
};

export type ChannelOption = {
    id: number;
    name: string;
    platform: string;
    platform_label: string;
};

/** One weekday × hour cell of the best-time heatmap (user's timezone). */
export type HeatCell = {
    /** 0 = Sunday ... 6 = Saturday. */
    day: number;
    hour: number;
    posts: number;
    reach: number;
    engagements: number;
    /** Σ engagements ÷ Σ reach; null when `enough` is false. */
    engagement_rate: number | null;
    /** At least `min_posts` posts: only these cells are coloured. */
    enough: boolean;
};

export type BestTime = {
    day: number;
    hour: number;
    label: string;
    posts: number;
    reach: number;
    engagement_rate: number | null;
    /** The rate shrunk toward the overall rate, used for ranking. */
    score: number;
};

export type ContentTypeRow = {
    type: 'text' | 'image' | 'multiple_images' | 'video';
    label: string;
    posts: number;
    reach: number;
    engagements: number;
    engagement_rate: number | null;
};

/** Last 90 days, 7d snapshots only (App\Services\Analytics\PostInsights). */
export type Insights = {
    days: number;
    timezone: string;
    start: string;
    end: string;
    checkpoint: string;
    min_posts: number;
    best_min_posts: number;
    posts: number;
    engagement_rate: number | null;
    heatmap: HeatCell[];
    min_rate: number | null;
    max_rate: number | null;
    best_times: BestTime[];
    content_types: ContentTypeRow[];
};

export type PlatformOption = { value: string; label: string };
