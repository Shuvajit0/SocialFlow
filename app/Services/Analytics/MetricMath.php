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
     * Engagement rate shrunk toward a prior, for ranking groups of very
     * different sizes: the group counts as if it also had `$priorPosts`
     * average posts (reach `$averageReach`) at `$priorRate`:
     *
     *   (Σ eng + k × prior_rate × avg_reach) / (Σ reach + k × avg_reach)
     *
     * So 3 lucky posts at 9% don't outrank 20 steady posts at 5%. With k = 0
     * it is the plain aggregate rate. Null when there is nothing to divide.
     */
    public static function shrunkEngagementRate(int $engagements, int $reach, ?float $priorRate, float $averageReach, int $priorPosts): ?float
    {
        $priorReach = $priorRate === null ? 0.0 : max(0, $priorPosts) * $averageReach;
        $denominator = $reach + $priorReach;

        if ($denominator <= 0) {
            return null;
        }

        return ($engagements + ($priorRate ?? 0.0) * $priorReach) / $denominator;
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
