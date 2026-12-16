/**
 * "Insights (last 90 days)": best time to post and the content type
 * comparison. Independent of the KPI range above it: always the last 90
 * days, and every post counted at its 7-day snapshot so posts of the same
 * age are compared.
 */
import { lazy, Suspense } from 'react';
import {
    BestTimeHeatmap,
    DAY_NAMES,
    hourLabel,
} from '@/components/analytics/best-time-heatmap';
import {
    Card,
    CardContent,
    CardDescription,
    CardHeader,
    CardTitle,
} from '@/components/ui/card';
import {
    Select,
    SelectContent,
    SelectItem,
    SelectTrigger,
    SelectValue,
} from '@/components/ui/select';
import { Skeleton } from '@/components/ui/skeleton';
import { formatDay, formatNumber, formatRate } from '@/lib/analytics-format';
import type { Insights, PlatformOption } from '@/types/analytics';

const ContentTypeBars = lazy(() =>
    import('@/components/analytics/charts').then((m) => ({
        default: m.ContentTypeBars,
    })),
);

const ALL = 'all';

export function InsightsSection({
    insights,
    platforms,
    platform,
    channelSelected,
    onPlatformChange,
}: {
    insights: Insights;
    platforms: PlatformOption[];
    platform: string | null;
    channelSelected: boolean;
    onPlatformChange: (platform: string | null) => void;
}) {
    const hasPosts = insights.posts > 0;

    return (
        <section className="flex flex-col gap-4" data-testid="insights">
            <div className="flex flex-wrap items-end justify-between gap-3 border-t pt-6">
                <div>
                    <h2 className="text-lg font-semibold">
                        Insights (last {insights.days} days)
                    </h2>
                    <p
                        className="text-sm text-muted-foreground"
                        data-testid="insights-note"
                    >
                        {formatDay(insights.start)} – {formatDay(insights.end)}{' '}
                        ({insights.timezone}). Each post counted at its 7-day
                        snapshot, so posts of the same age are compared; newer
                        posts are left out. Not affected by the date range
                        above.
                    </p>
                </div>
                <Select
                    value={platform ?? ALL}
                    onValueChange={(v) =>
                        onPlatformChange(v === ALL ? null : v)
                    }
                    disabled={channelSelected}
                >
                    <SelectTrigger
                        className="w-48"
                        aria-label="Insights platform"
                        title={
                            channelSelected
                                ? 'A channel is selected above'
                                : undefined
                        }
                    >
                        <SelectValue />
                    </SelectTrigger>
                    <SelectContent>
                        <SelectItem value={ALL}>All platforms</SelectItem>
                        {platforms.map((p) => (
                            <SelectItem key={p.value} value={p.value}>
                                {p.label}
                            </SelectItem>
                        ))}
                    </SelectContent>
                </Select>
            </div>

            {hasPosts ? (
                <div className="grid gap-6 xl:grid-cols-3">
                    <Card className="xl:col-span-2">
                        <CardHeader>
                            <CardTitle>Best time to post</CardTitle>
                            <CardDescription>
                                Engagement rate (Σ engagements ÷ Σ reach) of{' '}
                                <span data-testid="insights-posts">
                                    {formatNumber(insights.posts)}
                                </span>{' '}
                                posts, by the weekday and hour they went out.
                            </CardDescription>
                        </CardHeader>
                        <CardContent className="flex flex-col gap-4">
                            <BestTimeHeatmap
                                cells={insights.heatmap}
                                minPosts={insights.min_posts}
                                minRate={insights.min_rate}
                                maxRate={insights.max_rate}
                            />
                            <HeatmapTable insights={insights} />
                        </CardContent>
                    </Card>
                    <div className="flex flex-col gap-6">
                        <BestTimes insights={insights} />
                        <ContentTypes insights={insights} />
                    </div>
                </div>
            ) : (
                <Card>
                    <CardContent
                        className="py-12 text-center text-sm text-muted-foreground"
                        data-testid="insights-empty"
                    >
                        No posts with a 7-day snapshot in the last{' '}
                        {insights.days} days yet.
                    </CardContent>
                </Card>
            )}
        </section>
    );
}

function BestTimes({ insights }: { insights: Insights }) {
    return (
        <Card>
            <CardHeader>
                <CardTitle>Best times</CardTitle>
                <CardDescription>
                    Hours with at least {insights.best_min_posts} posts, ranked
                    so a few lucky posts don&apos;t outrank a steady hour.
                </CardDescription>
            </CardHeader>
            <CardContent>
                {insights.best_times.length > 0 ? (
                    <ol
                        className="flex flex-col gap-2"
                        data-testid="best-times"
                    >
                        {insights.best_times.map((slot, i) => (
                            <li
                                key={`${slot.day}-${slot.hour}`}
                                className="flex items-baseline justify-between gap-3 text-sm"
                            >
                                <span>
                                    <span className="mr-2 text-muted-foreground tabular-nums">
                                        {i + 1}.
                                    </span>
                                    <span className="font-medium">
                                        {slot.label}
                                    </span>
                                </span>
                                <span className="text-muted-foreground tabular-nums">
                                    {formatRate(slot.engagement_rate)} ·{' '}
                                    {formatNumber(slot.posts)} posts
                                </span>
                            </li>
                        ))}
                    </ol>
                ) : (
                    <p
                        className="text-sm text-muted-foreground"
                        data-testid="best-times-empty"
                    >
                        Not enough data yet: no hour has{' '}
                        {insights.best_min_posts} or more posts.
                    </p>
                )}
            </CardContent>
        </Card>
    );
}

function ContentTypes({ insights }: { insights: Insights }) {
    return (
        <Card>
            <CardHeader>
                <CardTitle>Content type</CardTitle>
                <CardDescription>
                    Text only, one image, several images or video.
                </CardDescription>
            </CardHeader>
            <CardContent className="flex flex-col gap-4">
                <Suspense
                    fallback={
                        <Skeleton
                            className="w-full"
                            style={{
                                height: insights.content_types.length * 40 + 24,
                            }}
                        />
                    }
                >
                    <ContentTypeBars rows={insights.content_types} />
                </Suspense>
                <table
                    className="w-full text-left text-sm"
                    data-testid="content-types"
                >
                    <thead className="text-xs text-muted-foreground">
                        <tr>
                            <th className="py-1 font-medium">Type</th>
                            <th className="py-1 text-right font-medium">
                                Posts
                            </th>
                            <th className="py-1 text-right font-medium">
                                Reach
                            </th>
                            <th className="py-1 text-right font-medium">
                                Engagement
                            </th>
                        </tr>
                    </thead>
                    <tbody className="tabular-nums">
                        {insights.content_types.map((row) => (
                            <tr
                                key={row.type}
                                className="border-t"
                                data-testid={`content-type-${row.type}`}
                            >
                                <td className="py-1.5">{row.label}</td>
                                <td className="py-1.5 text-right">
                                    {formatNumber(row.posts)}
                                </td>
                                <td className="py-1.5 text-right">
                                    {formatNumber(row.reach)}
                                </td>
                                <td className="py-1.5 text-right">
                                    {formatRate(row.engagement_rate)}
                                </td>
                            </tr>
                        ))}
                    </tbody>
                </table>
            </CardContent>
        </Card>
    );
}

/** The heatmap's coloured cells as text (the table view). */
function HeatmapTable({ insights }: { insights: Insights }) {
    const rows = insights.heatmap
        .filter((c) => c.enough)
        .sort((a, b) => a.day - b.day || a.hour - b.hour);

    return (
        <details className="text-sm">
            <summary className="cursor-pointer text-muted-foreground">
                View as table ({rows.length} hours with enough data)
            </summary>
            <table className="mt-2 w-full text-left">
                <thead className="text-xs text-muted-foreground">
                    <tr>
                        <th className="py-1 font-medium">When</th>
                        <th className="py-1 text-right font-medium">Posts</th>
                        <th className="py-1 text-right font-medium">Reach</th>
                        <th className="py-1 text-right font-medium">
                            Engagement
                        </th>
                    </tr>
                </thead>
                <tbody className="tabular-nums">
                    {rows.map((c) => (
                        <tr key={`${c.day}-${c.hour}`} className="border-t">
                            <td className="py-1">
                                {DAY_NAMES[c.day]} {hourLabel(c.hour)}
                            </td>
                            <td className="py-1 text-right">
                                {formatNumber(c.posts)}
                            </td>
                            <td className="py-1 text-right">
                                {formatNumber(c.reach)}
                            </td>
                            <td className="py-1 text-right">
                                {formatRate(c.engagement_rate)}
                            </td>
                        </tr>
                    ))}
                </tbody>
            </table>
        </details>
    );
}
