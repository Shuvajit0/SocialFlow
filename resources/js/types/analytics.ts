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
