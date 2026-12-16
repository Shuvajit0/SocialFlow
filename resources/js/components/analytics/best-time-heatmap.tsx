/**
 * Weekday × hour heatmap of the aggregate engagement rate (Σ engagements ÷
 * Σ reach of the posts that went out in that hour, user's timezone).
 *
 * Colour: one sequential blue ramp (--viz-heat-1..5, light -> dark for
 * low -> high; its own validated steps in dark mode). Only cells with at
 * least `minPosts` posts are coloured; fewer posts get a neutral hatch and
 * "not enough data", never a colour. Hovering or focusing a cell shows its
 * numbers; the best-times list and the table below are the text view.
 */
import { useState } from 'react';
import { formatNumber, formatRate } from '@/lib/analytics-format';
import { cn } from '@/lib/utils';
import type { HeatCell } from '@/types/analytics';

export const DAY_NAMES = [
    'Sunday',
    'Monday',
    'Tuesday',
    'Wednesday',
    'Thursday',
    'Friday',
    'Saturday',
];

const STEPS = 5;

export function hourLabel(hour: number): string {
    const suffix = hour < 12 ? 'AM' : 'PM';

    return `${hour % 12 === 0 ? 12 : hour % 12} ${suffix}`;
}

/** 1..5: equal-width bins between the lowest and highest coloured rate. */
function step(rate: number, min: number, max: number): number {
    if (max <= min) {
        return 3;
    }

    return Math.min(
        STEPS,
        1 + Math.floor(((rate - min) / (max - min)) * STEPS),
    );
}

const HATCH =
    'repeating-linear-gradient(135deg, var(--viz-hatch) 0 1px, transparent 1px 5px)';

function describe(cell: HeatCell, minPosts: number): string {
    const when = `${DAY_NAMES[cell.day]} ${hourLabel(cell.hour)}`;
    const posts = `${formatNumber(cell.posts)} ${cell.posts === 1 ? 'post' : 'posts'}`;

    if (cell.posts === 0) {
        return `${when}: no posts`;
    }

    if (!cell.enough) {
        return `${when}: not enough data (${posts}, needs ${minPosts})`;
    }

    return `${when}: ${formatRate(cell.engagement_rate)} engagement rate · ${posts} · ${formatNumber(cell.reach)} reach`;
}

export function BestTimeHeatmap({
    cells,
    minPosts,
    minRate,
    maxRate,
}: {
    cells: HeatCell[];
    minPosts: number;
    minRate: number | null;
    maxRate: number | null;
}) {
    const [active, setActive] = useState<HeatCell | null>(null);
    const byKey = new Map(cells.map((c) => [`${c.day}:${c.hour}`, c]));
    const hours = Array.from({ length: 24 }, (_, h) => h);

    const background = (cell: HeatCell): string | undefined => {
        if (
            !cell.enough ||
            cell.engagement_rate === null ||
            minRate === null ||
            maxRate === null
        ) {
            return undefined;
        }

        return `var(--viz-heat-${step(cell.engagement_rate, minRate, maxRate)})`;
    };

    return (
        <div className="flex flex-col gap-3">
            <p
                className="min-h-5 text-sm text-muted-foreground"
                aria-live="polite"
                data-testid="heatmap-detail"
            >
                {active
                    ? describe(active, minPosts)
                    : 'Hover or focus a cell to see its numbers.'}
            </p>

            <div className="overflow-x-auto">
                <div
                    role="grid"
                    aria-label="Engagement rate by weekday and hour"
                    data-testid="heatmap"
                    className="grid min-w-[640px] gap-[2px]"
                    style={{
                        gridTemplateColumns:
                            '2.75rem repeat(24, minmax(0, 1fr))',
                    }}
                    onMouseLeave={() => setActive(null)}
                >
                    <div role="row" className="contents">
                        <div role="columnheader" />
                        {hours.map((h) => (
                            <div
                                key={h}
                                role="columnheader"
                                aria-label={hourLabel(h)}
                                className="text-center text-[11px] text-[color:var(--viz-axis-text)] tabular-nums"
                            >
                                {h % 3 === 0
                                    ? hourLabel(h).replace(' ', '')
                                    : ''}
                            </div>
                        ))}
                    </div>

                    {DAY_NAMES.map((name, day) => (
                        <div role="row" key={day} className="contents">
                            <div
                                role="rowheader"
                                className="flex items-center text-xs text-[color:var(--viz-axis-text)]"
                            >
                                {name.slice(0, 3)}
                            </div>
                            {hours.map((hour) => {
                                const cell = byKey.get(`${day}:${hour}`) ?? {
                                    day,
                                    hour,
                                    posts: 0,
                                    reach: 0,
                                    engagements: 0,
                                    engagement_rate: null,
                                    enough: false,
                                };
                                const fill = background(cell);
                                const isActive =
                                    active?.day === day &&
                                    active?.hour === hour;

                                return (
                                    <div
                                        key={hour}
                                        role="gridcell"
                                        tabIndex={0}
                                        aria-label={describe(cell, minPosts)}
                                        data-testid={`heatmap-cell-${day}-${hour}`}
                                        data-enough={
                                            cell.enough ? 'true' : 'false'
                                        }
                                        data-posts={cell.posts}
                                        onMouseEnter={() => setActive(cell)}
                                        onFocus={() => setActive(cell)}
                                        onBlur={() => setActive(null)}
                                        className={cn(
                                            'aspect-square min-h-5 rounded-[3px] outline-none',
                                            'focus-visible:ring-2 focus-visible:ring-ring focus-visible:ring-offset-1',
                                            isActive &&
                                                'ring-2 ring-foreground ring-offset-1 ring-offset-background',
                                        )}
                                        style={{
                                            backgroundColor:
                                                fill ?? 'var(--viz-heat-empty)',
                                            backgroundImage:
                                                !fill && cell.posts > 0
                                                    ? HATCH
                                                    : undefined,
                                        }}
                                    />
                                );
                            })}
                        </div>
                    ))}
                </div>
            </div>

            <HeatLegend
                minPosts={minPosts}
                minRate={minRate}
                maxRate={maxRate}
            />
        </div>
    );
}

function HeatLegend({
    minPosts,
    minRate,
    maxRate,
}: {
    minPosts: number;
    minRate: number | null;
    maxRate: number | null;
}) {
    return (
        <div
            className="flex flex-wrap items-center gap-x-6 gap-y-2 text-xs text-muted-foreground"
            data-testid="heatmap-legend"
        >
            <div className="flex items-center gap-2">
                <span className="tabular-nums">{formatRate(minRate, 1)}</span>
                <div className="flex gap-[2px]" aria-hidden>
                    {Array.from({ length: STEPS }, (_, i) => (
                        <span
                            key={i}
                            className="h-3 w-5 rounded-[2px]"
                            style={{
                                backgroundColor: `var(--viz-heat-${i + 1})`,
                            }}
                        />
                    ))}
                </div>
                <span className="tabular-nums">{formatRate(maxRate, 1)}</span>
                <span>engagement rate</span>
            </div>
            <div className="flex items-center gap-2">
                <span
                    aria-hidden
                    className="h-3 w-3 rounded-[2px]"
                    style={{
                        backgroundColor: 'var(--viz-heat-empty)',
                        backgroundImage: HATCH,
                    }}
                />
                <span>Not enough data (fewer than {minPosts} posts)</span>
            </div>
            <div className="flex items-center gap-2">
                <span
                    aria-hidden
                    className="h-3 w-3 rounded-[2px]"
                    style={{ backgroundColor: 'var(--viz-heat-empty)' }}
                />
                <span>No posts</span>
            </div>
        </div>
    );
}
