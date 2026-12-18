import { Head, Link, router, usePage } from '@inertiajs/react';
import {
    ArrowDownRight,
    ArrowUpRight,
    BarChart3,
    ExternalLink,
    Link2,
    Minus,
} from 'lucide-react';
import { lazy, Suspense } from 'react';
import PostController from '@/actions/App/Http/Controllers/PostController';
import { InsightsSection } from '@/components/analytics/insights';
import {
    RecentReports,
    ReportExportMenu,
} from '@/components/analytics/report-export';
import type { RecentReport } from '@/components/analytics/report-export';
import { EmptyState } from '@/components/empty-state';
import { ChecklistCard } from '@/components/onboarding/checklist-card';
import type { OnboardingState } from '@/components/onboarding/checklist-card';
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
import { ToggleGroup, ToggleGroupItem } from '@/components/ui/toggle-group';
import {
    EMPTY,
    formatChange,
    formatDay,
    formatNumber,
    formatRate,
    formatSigned,
} from '@/lib/analytics-format';
import { useTranslation } from '@/lib/i18n';
import { dashboard } from '@/routes';
import { index as channelsIndex } from '@/routes/channels';
import { create as createPost } from '@/routes/posts';
import type {
    Analytics,
    ChannelOption,
    Insights,
    Kpi,
    PlatformOption,
} from '@/types/analytics';

// The chart library is only downloaded when the dashboard renders charts.
const TrendCharts = lazy(() =>
    import('@/components/analytics/charts').then((m) => ({
        default: m.TrendCharts,
    })),
);
const PlatformBars = lazy(() =>
    import('@/components/analytics/charts').then((m) => ({
        default: m.PlatformBars,
    })),
);

type Props = {
    filters: { range: number; channel: number | null; platform: string | null };
    ranges: number[];
    channels: ChannelOption[];
    platforms: PlatformOption[];
    analytics: Analytics;
    insights: Insights;
    reports: RecentReport[];
    /** Anything published yet, in any period (empty state). */
    hasPublished: boolean;
    /** The getting-started checklist; null when hidden. */
    onboarding: OnboardingState | null;
};

const ALL = 'all';

export default function Dashboard({
    filters,
    ranges,
    channels,
    platforms,
    analytics,
    insights,
    reports,
    hasPublished,
    onboarding,
}: Props) {
    const { t } = useTranslation();
    const { currentWorkspace } = usePage().props;
    const visit = (next: Partial<Props['filters']>) => {
        const query = { ...filters, ...next };

        // A channel already implies its platform.
        if (query.channel) {
            query.platform = null;
        }

        router.get(
            dashboard.url({
                query: {
                    range: query.range,
                    ...(query.channel ? { channel: query.channel } : {}),
                    ...(query.platform ? { platform: query.platform } : {}),
                },
            }),
            {},
            { preserveScroll: true, preserveState: true },
        );
    };

    const { kpis, range } = analytics;
    const hasPosts = analytics.posts > 0;

    return (
        <>
            <Head title="Dashboard" />
            <div className="flex h-full flex-1 flex-col gap-6 overflow-x-auto p-4">
                {onboarding && <ChecklistCard state={onboarding} />}
                <div className="flex flex-wrap items-center justify-between gap-3">
                    <div>
                        <h1 className="text-xl font-semibold">Analytics</h1>
                        <p
                            className="text-sm text-muted-foreground"
                            data-testid="range-label"
                        >
                            {formatDay(range.start)} – {formatDay(range.end)} (
                            {range.timezone})
                        </p>
                    </div>
                    <div className="flex flex-wrap items-center gap-3">
                        <Select
                            value={
                                filters.channel ? String(filters.channel) : ALL
                            }
                            onValueChange={(v) =>
                                visit({ channel: v === ALL ? null : Number(v) })
                            }
                        >
                            <SelectTrigger
                                className="w-56"
                                aria-label="Channel"
                            >
                                <SelectValue />
                            </SelectTrigger>
                            <SelectContent>
                                <SelectItem value={ALL}>
                                    All channels
                                </SelectItem>
                                {channels.map((c) => (
                                    <SelectItem key={c.id} value={String(c.id)}>
                                        {c.name} · {c.platform_label}
                                    </SelectItem>
                                ))}
                            </SelectContent>
                        </Select>
                        <ToggleGroup
                            type="single"
                            variant="outline"
                            value={String(filters.range)}
                            onValueChange={(v) =>
                                v && visit({ range: Number(v) })
                            }
                            aria-label="Date range"
                        >
                            {ranges.map((days) => (
                                <ToggleGroupItem
                                    key={days}
                                    value={String(days)}
                                    className="px-3"
                                >
                                    {days} days
                                </ToggleGroupItem>
                            ))}
                        </ToggleGroup>
                        <ReportExportMenu filters={filters} />
                    </div>
                </div>

                <RecentReports reports={reports} />

                <section className="flex flex-col gap-2">
                    <div className="grid gap-4 sm:grid-cols-2 xl:grid-cols-4">
                        <KpiCard
                            testId="kpi-reach"
                            title="Total reach"
                            kpi={kpis.reach}
                            format={formatNumber}
                        />
                        <KpiCard
                            testId="kpi-impressions"
                            title="Impressions"
                            kpi={kpis.impressions}
                            format={formatNumber}
                        />
                        <KpiCard
                            testId="kpi-engagement"
                            title="Engagement rate"
                            kpi={kpis.engagement_rate}
                            format={(v) => formatRate(v)}
                            hint="(likes + comments + shares) ÷ reach, across all posts"
                        />
                        <KpiCard
                            testId="kpi-followers"
                            title="Follower growth"
                            kpi={kpis.follower_growth}
                            format={formatSigned}
                        />
                    </div>
                    <p
                        className="text-xs text-muted-foreground"
                        data-testid="comparison-note"
                    >
                        Compared with the previous period (
                        {formatDay(range.previous_start)} –{' '}
                        {formatDay(range.previous_end)}) as it looked{' '}
                        {range.days} days ago.
                    </p>
                </section>

                {hasPosts ? (
                    <>
                        <Card>
                            <CardHeader>
                                <CardTitle>Trend</CardTitle>
                                <CardDescription>
                                    {formatNumber(analytics.posts)} published{' '}
                                    {analytics.posts === 1 ? 'post' : 'posts'},
                                    by the day they went out.
                                </CardDescription>
                            </CardHeader>
                            <CardContent>
                                <Suspense
                                    fallback={<ChartSkeleton height={448} />}
                                >
                                    <TrendCharts series={analytics.series} />
                                </Suspense>
                                <DailyTable analytics={analytics} />
                            </CardContent>
                        </Card>

                        <div className="grid gap-6 xl:grid-cols-2">
                            <TopPosts analytics={analytics} />
                            <Platforms analytics={analytics} />
                        </div>
                    </>
                ) : channels.length === 0 ? (
                    <EmptyState
                        icon={Link2}
                        testId="analytics-empty"
                        title={t('Connect a channel to see analytics')}
                        description={t(
                            'Reach, engagement and the best time to post appear here once a connected channel has published posts.',
                        )}
                        action={
                            currentWorkspace?.can.viewWorkspaceTools
                                ? {
                                      label: t('Connect a channel'),
                                      href: channelsIndex.url(),
                                  }
                                : null
                        }
                    />
                ) : !hasPublished ? (
                    <EmptyState
                        icon={BarChart3}
                        testId="analytics-empty"
                        title={t('Publish your first post')}
                        description={t(
                            'Metrics show up here an hour after a post goes out, and fill in over its first week.',
                        )}
                        action={
                            currentWorkspace?.can.editContent
                                ? {
                                      label: t('Write a post'),
                                      href: createPost.url(),
                                  }
                                : null
                        }
                    />
                ) : (
                    <Card>
                        <CardContent
                            className="py-12 text-center text-sm text-muted-foreground"
                            data-testid="analytics-empty"
                        >
                            {t(
                                'No published posts in this period yet. Try a longer range or another channel.',
                            )}
                        </CardContent>
                    </Card>
                )}

                <InsightsSection
                    insights={insights}
                    platforms={platforms}
                    platform={filters.platform}
                    channelSelected={filters.channel !== null}
                    onPlatformChange={(platform) => visit({ platform })}
                />
            </div>
        </>
    );
}

function KpiCard({
    title,
    kpi,
    format,
    hint,
    testId,
}: {
    title: string;
    kpi: Kpi;
    format: (value: number | null) => string;
    hint?: string;
    testId: string;
}) {
    return (
        <Card data-testid={testId} className="gap-2 py-4">
            <CardHeader className="px-4">
                <CardDescription title={hint}>{title}</CardDescription>
            </CardHeader>
            <CardContent className="flex items-end justify-between gap-2 px-4">
                <span
                    className="text-2xl font-semibold tabular-nums"
                    data-testid={`${testId}-value`}
                >
                    {format(kpi.value)}
                </span>
                <ChangeBadge
                    change={kpi.change}
                    unit={kpi.change_unit}
                    previous={format(kpi.previous)}
                    testId={`${testId}-change`}
                />
            </CardContent>
        </Card>
    );
}

function ChangeBadge({
    change,
    unit,
    previous,
    testId,
}: {
    change: number | null;
    unit: Kpi['change_unit'];
    previous: string;
    testId: string;
}) {
    if (change === null) {
        return (
            <span
                className="text-xs text-muted-foreground"
                title="Nothing to compare with"
                data-testid={testId}
            >
                no comparison
            </span>
        );
    }

    const text = formatChange(change, unit);
    const rounded = Number(change.toFixed(unit === 'pp' ? 2 : 1));
    const Icon =
        rounded > 0 ? ArrowUpRight : rounded < 0 ? ArrowDownRight : Minus;
    const tone =
        rounded > 0
            ? 'text-emerald-700 dark:text-emerald-400'
            : rounded < 0
              ? 'text-red-700 dark:text-red-400'
              : 'text-muted-foreground';

    return (
        <span
            className={`inline-flex items-center gap-0.5 text-xs font-medium tabular-nums ${tone}`}
            title={`Previous period: ${previous}`}
            data-testid={testId}
        >
            <Icon className="size-3.5" aria-hidden />
            {text}
            <span className="sr-only"> vs previous period ({previous})</span>
        </span>
    );
}

function ChartSkeleton({ height }: { height: number }) {
    return <Skeleton className="w-full" style={{ height }} />;
}

/** The table view of the trend charts. */
function DailyTable({ analytics }: { analytics: Analytics }) {
    return (
        <details className="mt-4 text-sm">
            <summary className="cursor-pointer text-muted-foreground">
                Show daily data
            </summary>
            <div className="mt-2 max-h-72 overflow-auto">
                <table className="w-full text-left">
                    <thead className="text-xs text-muted-foreground">
                        <tr>
                            <th className="py-1 font-medium">Day</th>
                            <th className="py-1 text-right font-medium">
                                Posts
                            </th>
                            <th className="py-1 text-right font-medium">
                                Reach
                            </th>
                            <th className="py-1 text-right font-medium">
                                Engagement rate
                            </th>
                        </tr>
                    </thead>
                    <tbody className="tabular-nums">
                        {analytics.series.map((p) => (
                            <tr key={p.date} className="border-t">
                                <td className="py-1">{formatDay(p.date)}</td>
                                <td className="py-1 text-right">
                                    {formatNumber(p.posts)}
                                </td>
                                <td className="py-1 text-right">
                                    {p.posts > 0
                                        ? formatNumber(p.reach)
                                        : EMPTY}
                                </td>
                                <td className="py-1 text-right">
                                    {formatRate(p.engagement_rate)}
                                </td>
                            </tr>
                        ))}
                    </tbody>
                </table>
            </div>
        </details>
    );
}

function TopPosts({ analytics }: { analytics: Analytics }) {
    return (
        <Card>
            <CardHeader>
                <CardTitle>Top posts</CardTitle>
                <CardDescription>By engagement rate.</CardDescription>
            </CardHeader>
            <CardContent>
                {analytics.top_posts.length === 0 ? (
                    <p className="text-sm text-muted-foreground">
                        No post has reached anyone yet.
                    </p>
                ) : (
                    <ol
                        className="flex flex-col divide-y"
                        data-testid="top-posts"
                    >
                        {analytics.top_posts.map((post, i) => (
                            <li
                                key={post.id}
                                className="flex gap-3 py-3 first:pt-0 last:pb-0"
                            >
                                <span className="w-4 shrink-0 text-sm text-muted-foreground tabular-nums">
                                    {i + 1}
                                </span>
                                <div className="min-w-0 flex-1">
                                    <Link
                                        href={PostController.show.url(
                                            post.post_id,
                                        )}
                                        className="line-clamp-2 text-sm hover:underline"
                                        dir="auto"
                                    >
                                        {post.excerpt}
                                    </Link>
                                    <div className="mt-1 flex flex-wrap items-center gap-x-2 text-xs text-muted-foreground">
                                        <span>{post.platform_label}</span>
                                        <span>·</span>
                                        <span>{post.channel_name}</span>
                                        {post.url && (
                                            <a
                                                href={post.url}
                                                target="_blank"
                                                rel="noreferrer"
                                                className="inline-flex items-center gap-0.5 hover:underline"
                                            >
                                                View{' '}
                                                <ExternalLink
                                                    className="size-3"
                                                    aria-hidden
                                                />
                                            </a>
                                        )}
                                    </div>
                                </div>
                                <div className="shrink-0 text-right text-sm tabular-nums">
                                    <div className="font-medium">
                                        {formatRate(post.engagement_rate)}
                                    </div>
                                    <div className="text-xs text-muted-foreground">
                                        {formatNumber(post.reach)} reach
                                    </div>
                                </div>
                            </li>
                        ))}
                    </ol>
                )}
            </CardContent>
        </Card>
    );
}

function Platforms({ analytics }: { analytics: Analytics }) {
    return (
        <Card>
            <CardHeader>
                <CardTitle>Platforms</CardTitle>
                <CardDescription>
                    How each platform did in this period.
                </CardDescription>
            </CardHeader>
            <CardContent className="flex flex-col gap-4">
                <Suspense
                    fallback={
                        <ChartSkeleton
                            height={analytics.platforms.length * 40 + 24}
                        />
                    }
                >
                    <PlatformBars platforms={analytics.platforms} />
                </Suspense>
                <table
                    className="w-full text-left text-sm"
                    data-testid="platform-table"
                >
                    <thead className="text-xs text-muted-foreground">
                        <tr>
                            <th className="py-1 font-medium">Platform</th>
                            <th className="py-1 text-right font-medium">
                                Posts
                            </th>
                            <th className="py-1 text-right font-medium">
                                Reach
                            </th>
                            <th className="py-1 text-right font-medium">
                                Impressions
                            </th>
                            <th className="py-1 text-right font-medium">
                                Engagement
                            </th>
                        </tr>
                    </thead>
                    <tbody className="tabular-nums">
                        {analytics.platforms.map((row) => (
                            <tr key={row.platform} className="border-t">
                                <td className="py-1.5">{row.label}</td>
                                <td className="py-1.5 text-right">
                                    {formatNumber(row.posts)}
                                </td>
                                <td className="py-1.5 text-right">
                                    {formatNumber(row.reach)}
                                </td>
                                <td className="py-1.5 text-right">
                                    {formatNumber(row.impressions)}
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

Dashboard.layout = {
    breadcrumbs: [
        {
            title: 'Dashboard',
            href: dashboard(),
        },
    ],
};
