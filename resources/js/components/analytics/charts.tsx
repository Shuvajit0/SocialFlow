/**
 * Recharts lives only in this module. The dashboard imports it with
 * React.lazy, so the chart library is a separate chunk that loads after
 * the page (and never on other pages).
 *
 * Two measures with different scales (reach, engagement rate) get two
 * charts on a shared date axis, never one chart with two y-axes. Every
 * chart is a single series in the validated slot-1 blue (--viz-series-1,
 * stepped separately for dark mode), so no legend is needed: the title
 * names the series.
 */
import type { ReactNode } from 'react';
import {
    Bar,
    BarChart,
    CartesianGrid,
    Line,
    LineChart,
    ResponsiveContainer,
    Tooltip,
    XAxis,
    YAxis,
} from 'recharts';
import {
    formatCompact,
    formatDay,
    formatNumber,
    formatRate,
} from '@/lib/analytics-format';
import type {
    ContentTypeRow,
    PlatformRow,
    SeriesPoint,
} from '@/types/analytics';

const SERIES = 'var(--viz-series-1)';
const GRID = 'var(--viz-grid)';
const AXIS_TICK = { fill: 'var(--viz-axis-text)', fontSize: 12 };

type TooltipRow = { label: string; value: string };

function TooltipCard({ title, rows }: { title: string; rows: TooltipRow[] }) {
    return (
        <div className="rounded-md border bg-popover px-3 py-2 text-xs text-popover-foreground shadow-md">
            <div className="mb-1 font-medium">{title}</div>
            {rows.map((row) => (
                <div key={row.label} className="flex justify-between gap-4">
                    <span className="text-muted-foreground">{row.label}</span>
                    <span className="font-medium tabular-nums">
                        {row.value}
                    </span>
                </div>
            ))}
        </div>
    );
}

type PayloadTooltipProps = {
    active?: boolean;
    payload?: ReadonlyArray<{ payload?: unknown }>;
};

function dayTooltip(
    render: (point: SeriesPoint) => TooltipRow[],
): (props: PayloadTooltipProps) => ReactNode {
    return function DayTooltip({ active, payload }: PayloadTooltipProps) {
        const point = payload?.[0]?.payload as SeriesPoint | undefined;

        if (!active || !point) {
            return null;
        }

        return (
            <TooltipCard title={formatDay(point.date)} rows={render(point)} />
        );
    };
}

function ChartFrame({
    title,
    height,
    children,
    testId,
}: {
    title: string;
    height: number;
    children: ReactNode;
    testId: string;
}) {
    return (
        <figure data-testid={testId} className="flex flex-col gap-2">
            <figcaption className="text-sm font-medium text-foreground">
                {title}
            </figcaption>
            <div style={{ height }} className="w-full">
                {/* ResponsiveContainer needs a sized parent. */}
                <ResponsiveContainer width="100%" height="100%">
                    {children as never}
                </ResponsiveContainer>
            </div>
        </figure>
    );
}

/**
 * Date ticks counted back from the last day, so the newest day is always
 * labelled: every day for 7, every 3rd for 30, every 8th for 90.
 */
function dateTicks(series: SeriesPoint[]): string[] {
    const n = series.length;
    const step = n <= 10 ? 1 : n <= 31 ? 3 : 8;

    return series.filter((_, i) => (n - 1 - i) % step === 0).map((p) => p.date);
}

type TrendPoint = SeriesPoint & { reach_bar: number | null };

export function TrendCharts({ series }: { series: SeriesPoint[] }) {
    // A day without posts has no bar (not a zero-height one, not a dip to 0).
    const data: TrendPoint[] = series.map((p) => ({
        ...p,
        reach_bar: p.posts > 0 ? p.reach : null,
    }));
    const ticks = dateTicks(series);
    // Both charts: the same band axis, margins and y-axis width, so a day
    // sits at the same x in each.
    const margin = { top: 8, right: 28, bottom: 0, left: 0 };
    const xAxis = (
        <XAxis
            dataKey="date"
            scale="band"
            ticks={ticks}
            interval={0}
            tickFormatter={formatDay}
            tick={AXIS_TICK}
            tickLine={false}
            axisLine={{ stroke: GRID }}
        />
    );

    return (
        <div className="flex flex-col gap-6">
            <ChartFrame
                title="Reach by publish day"
                height={200}
                testId="chart-reach"
            >
                <BarChart
                    data={data}
                    margin={margin}
                    syncId="trend"
                    barCategoryGap="20%"
                >
                    <CartesianGrid vertical={false} stroke={GRID} />
                    {xAxis}
                    <YAxis
                        tickFormatter={(v: number) => formatCompact(v)}
                        tick={AXIS_TICK}
                        tickLine={false}
                        axisLine={false}
                        width={48}
                        allowDecimals={false}
                    />
                    <Tooltip
                        cursor={{ fill: 'var(--viz-hover)' }}
                        content={dayTooltip((p) => [
                            {
                                label: 'Reach',
                                value:
                                    p.posts > 0 ? formatNumber(p.reach) : '—',
                            },
                            { label: 'Posts', value: formatNumber(p.posts) },
                        ])}
                    />
                    <Bar
                        dataKey="reach_bar"
                        fill={SERIES}
                        maxBarSize={24}
                        radius={[4, 4, 0, 0]}
                        isAnimationActive={false}
                    />
                </BarChart>
            </ChartFrame>

            <ChartFrame
                title="Engagement rate by publish day"
                height={200}
                testId="chart-engagement"
            >
                <LineChart data={data} margin={margin} syncId="trend">
                    <CartesianGrid vertical={false} stroke={GRID} />
                    {xAxis}
                    <YAxis
                        tickFormatter={(v: number) => formatRate(v, 1)}
                        tick={AXIS_TICK}
                        tickLine={false}
                        axisLine={false}
                        width={48}
                    />
                    <Tooltip
                        cursor={{
                            stroke: 'var(--viz-axis-text)',
                            strokeWidth: 1,
                        }}
                        content={dayTooltip((p) => [
                            {
                                label: 'Engagement rate',
                                value: formatRate(p.engagement_rate),
                            },
                            { label: 'Posts', value: formatNumber(p.posts) },
                        ])}
                    />
                    {/* Straight segments between measured days; a day without
                        reach has no rate, so the line breaks there. */}
                    <Line
                        type="linear"
                        dataKey="engagement_rate"
                        stroke={SERIES}
                        strokeWidth={2}
                        dot={{
                            r: 4,
                            fill: SERIES,
                            stroke: 'var(--background)',
                            strokeWidth: 2,
                        }}
                        activeDot={{
                            r: 5,
                            stroke: 'var(--background)',
                            strokeWidth: 2,
                        }}
                        connectNulls={false}
                        isAnimationActive={false}
                    />
                </LineChart>
            </ChartFrame>
        </div>
    );
}

export function PlatformBars({ platforms }: { platforms: PlatformRow[] }) {
    return (
        <ChartFrame
            title="Reach by platform"
            height={Math.max(96, platforms.length * 40 + 24)}
            testId="chart-platforms"
        >
            <BarChart
                data={platforms}
                layout="vertical"
                margin={{ top: 0, right: 12, bottom: 0, left: 0 }}
                barCategoryGap={8}
            >
                <CartesianGrid horizontal={false} stroke={GRID} />
                <XAxis
                    type="number"
                    tickFormatter={(v: number) => formatCompact(v)}
                    tick={AXIS_TICK}
                    tickLine={false}
                    axisLine={false}
                    allowDecimals={false}
                />
                <YAxis
                    type="category"
                    dataKey="label"
                    tick={AXIS_TICK}
                    tickLine={false}
                    axisLine={false}
                    width={80}
                />
                <Tooltip
                    cursor={{ fill: 'var(--viz-hover)' }}
                    content={({ active, payload }: PayloadTooltipProps) => {
                        const row = payload?.[0]?.payload as
                            | PlatformRow
                            | undefined;

                        if (!active || !row) {
                            return null;
                        }

                        return (
                            <TooltipCard
                                title={row.label}
                                rows={[
                                    {
                                        label: 'Reach',
                                        value: formatNumber(row.reach),
                                    },
                                    {
                                        label: 'Engagement rate',
                                        value: formatRate(row.engagement_rate),
                                    },
                                    {
                                        label: 'Posts',
                                        value: formatNumber(row.posts),
                                    },
                                ]}
                            />
                        );
                    }}
                />
                <Bar
                    dataKey="reach"
                    fill={SERIES}
                    barSize={16}
                    radius={[0, 4, 4, 0]}
                    isAnimationActive={false}
                />
            </BarChart>
        </ChartFrame>
    );
}

/**
 * Engagement rate by content type (one series, slot-1 blue). A type
 * without posts has no bar (not a zero-length one).
 */
export function ContentTypeBars({ rows }: { rows: ContentTypeRow[] }) {
    return (
        <ChartFrame
            title="Engagement rate by content type"
            height={rows.length * 40 + 24}
            testId="chart-content-types"
        >
            <BarChart
                data={rows}
                layout="vertical"
                margin={{ top: 0, right: 12, bottom: 0, left: 0 }}
                barCategoryGap={8}
            >
                <CartesianGrid horizontal={false} stroke={GRID} />
                <XAxis
                    type="number"
                    tickFormatter={(v: number) => formatRate(v, 1)}
                    tick={AXIS_TICK}
                    tickLine={false}
                    axisLine={false}
                />
                <YAxis
                    type="category"
                    dataKey="label"
                    tick={AXIS_TICK}
                    tickLine={false}
                    axisLine={false}
                    width={112}
                />
                <Tooltip
                    cursor={{ fill: 'var(--viz-hover)' }}
                    content={({ active, payload }: PayloadTooltipProps) => {
                        const row = payload?.[0]?.payload as
                            | ContentTypeRow
                            | undefined;

                        if (!active || !row) {
                            return null;
                        }

                        return (
                            <TooltipCard
                                title={row.label}
                                rows={[
                                    {
                                        label: 'Engagement rate',
                                        value: formatRate(row.engagement_rate),
                                    },
                                    {
                                        label: 'Reach',
                                        value: formatNumber(row.reach),
                                    },
                                    {
                                        label: 'Posts',
                                        value: formatNumber(row.posts),
                                    },
                                ]}
                            />
                        );
                    }}
                />
                <Bar
                    dataKey="engagement_rate"
                    fill={SERIES}
                    barSize={16}
                    radius={[0, 4, 4, 0]}
                    isAnimationActive={false}
                />
            </BarChart>
        </ChartFrame>
    );
}
