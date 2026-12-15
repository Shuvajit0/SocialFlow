<?php

namespace App\Services\Analytics;

/**
 * The analytics formulas, in one place.
 */
final class MetricMath
{
    /**
     * (likes + comments + shares) / reach, as a fraction. Null (not 0) when
     * nobody was reached: "no data" is not "no engagement".
     */
    public static function engagementRate(int $likes, int $comments, int $shares, int $reach): ?float
    {
        if ($reach <= 0) {
            return null;
        }

        return ($likes + $comments + $shares) / $reach;
    }

    /**
     * Engagement rate of several posts together: Σ engagements / Σ reach over
     * the posts with reach > 0. Never the average of per-post rates, which
     * would let a 10-reach post weigh as much as a 10,000-reach one.
     *
     * @param  iterable<array{likes: int, comments: int, shares: int, reach: int}>  $rows
     */
    public static function aggregateEngagementRate(iterable $rows): ?float
    {
        $engagements = 0;
        $reach = 0;

        foreach ($rows as $row) {
            $rowReach = (int) ($row['reach'] ?? 0);

            if ($rowReach <= 0) {
                continue;
            }

            $engagements += (int) ($row['likes'] ?? 0) + (int) ($row['comments'] ?? 0) + (int) ($row['shares'] ?? 0);
            $reach += $rowReach;
        }

        return $reach > 0 ? $engagements / $reach : null;
    }

    /**
     * Relative change in percent: (current − previous) / previous × 100.
     * Null when there is nothing to compare with (previous null or 0).
     */
    public static function percentChange(int|float|null $current, int|float|null $previous): ?float
    {
        if ($current === null || $previous === null || (float) $previous === 0.0) {
            return null;
        }

        return ($current - $previous) / abs($previous) * 100;
    }

    /**
     * Change of a rate in percentage points: 0.0352 → 0.0357 is +0.05 pp.
     * Used for the engagement rate, where a relative % of a % confuses.
     */
    public static function percentagePointChange(?float $current, ?float $previous): ?float
    {
        if ($current === null || $previous === null) {
            return null;
        }

        return ($current - $previous) * 100;
    }
}
