<?php

namespace App\Services\Analytics;

use App\Enums\PostStatus;
use App\Enums\PostTargetStatus;
use App\Models\Channel;
use App\Models\ChannelMetric;
use App\Models\PostMetric;
use App\Models\PostTarget;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection as EloquentCollection;
use Illuminate\Support\Collection;
use Illuminate\Support\Str;

/**
 * Builds the analytics dashboard for the current workspace. Every query is
 * tenant-scoped by the models' WorkspaceScope (never acrossWorkspaces()).
 *
 * Post-level numbers (reach, impressions, engagement) use, per published
 * target in the period, its latest snapshot captured no later than `asOf`:
 * now for the current period, now − days for the previous one, so both
 * periods compare posts of the same age. Drafts never count.
 *
 * Engagement rate of several posts is always Σ engagements / Σ reach
 * (MetricMath::aggregateEngagementRate), never an average of post rates.
 */
class AnalyticsDashboard
{
    public const TOP_POSTS = 5;

    /**
     * @return array<string, mixed>
     */
    public function build(DateRange $range, ?Channel $channel = null): array
    {
        $channelId = $channel?->id;
        $current = $this->periodRows($range->start, $range->end, $range->now, $channelId);
        $previous = $this->periodRows($range->previousStart, $range->previousEnd, $range->previousAsOf, $channelId);

        $totals = $this->totals($current);
        $previousTotals = $this->totals($previous);
        $followers = $this->followerGrowth($range->start, $range->end, $channelId);
        $previousFollowers = $this->followerGrowth($range->previousStart, $range->previousEnd, $channelId);

        return [
            'range' => $range->toArray(),
            'kpis' => [
                'reach' => $this->kpi($totals['reach'], $previousTotals['reach']),
                'impressions' => $this->kpi($totals['impressions'], $previousTotals['impressions']),
                // A rate: its change is in percentage points, not relative %.
                'engagement_rate' => $this->kpi($totals['engagement_rate'], $previousTotals['engagement_rate'], pointChange: true),
                'follower_growth' => $this->kpi($followers, $previousFollowers),
            ],
            'posts' => $totals['posts'],
            'series' => $this->series($range, $current),
            'top_posts' => $this->topPosts($current),
            'platforms' => $this->platforms($current),
        ];
    }

    /**
     * Totals of one period, with each target read as of `$asOf`.
     *
     * @return array{posts: int, reach: int, impressions: int, engagements: int, engagement_rate: float|null}
     */
    public function periodTotals(CarbonImmutable $start, CarbonImmutable $end, CarbonImmutable $asOf, ?int $channelId = null): array
    {
        return $this->totals($this->periodRows($start, $end, $asOf, $channelId));
    }

    /**
     * Published targets of the period with their latest snapshot as of `$asOf`.
     *
     * @return Collection<int, array{target: PostTarget, likes: int, comments: int, shares: int, reach: int, impressions: int}>
     */
    public function periodRows(CarbonImmutable $start, CarbonImmutable $end, CarbonImmutable $asOf, ?int $channelId): Collection
    {
        $targets = $this->targetsQuery($start, $end, $channelId)->orderBy('published_at')->get();

        if ($targets->isEmpty()) {
            return collect();
        }

        return $this->withMetrics($targets, $asOf);
    }

    /**
     * The published, non-draft targets of [start, end): what every report
     * counts (the CSV export chunks over this same query).
     *
     * @return Builder<PostTarget>
     */
    public function targetsQuery(CarbonImmutable $start, CarbonImmutable $end, ?int $channelId): Builder
    {
        return PostTarget::query()
            ->with(['channel:id,workspace_id,name,provider', 'post:id,workspace_id,content,status'])
            ->where('status', PostTargetStatus::Published)
            ->where('published_at', '>=', $start)
            ->where('published_at', '<', $end)
            ->whereHas('post', fn (Builder $q) => $q->where('status', '!=', PostStatus::Draft))
            ->when($channelId !== null, fn (Builder $q) => $q->where('channel_id', $channelId));
    }

    /**
     * Each target with the counters of its latest snapshot as of `$asOf`.
     *
     * @param  EloquentCollection<int, PostTarget>  $targets
     * @return Collection<int, array{target: PostTarget, likes: int, comments: int, shares: int, reach: int, impressions: int}>
     */
    public function withMetrics(EloquentCollection $targets, CarbonImmutable $asOf): Collection
    {
        // Oldest first, so the last one per target wins.
        $latest = [];
        PostMetric::query()
            ->whereIn('post_target_id', $targets->modelKeys())
            ->where('captured_at', '<=', $asOf)
            ->orderBy('captured_at')
            ->orderBy('id')
            ->get(['id', 'post_target_id', ...PostMetric::COUNTERS, 'captured_at'])
            ->each(function (PostMetric $metric) use (&$latest): void {
                $latest[$metric->post_target_id] = $metric;
            });

        return $targets->map(function (PostTarget $target) use ($latest): array {
            $metric = $latest[$target->id] ?? null;

            return [
                'target' => $target,
                'likes' => $metric->likes ?? 0,
                'comments' => $metric->comments ?? 0,
                'shares' => $metric->shares ?? 0,
                'reach' => $metric->reach ?? 0,
                'impressions' => $metric->impressions ?? 0,
            ];
        })->values();
    }

    /**
     * @param  Collection<int, array<string, mixed>>  $rows
     * @return array{posts: int, reach: int, impressions: int, engagements: int, engagement_rate: float|null}
     */
    protected function totals(Collection $rows): array
    {
        return [
            'posts' => $rows->count(),
            'reach' => (int) $rows->sum('reach'),
            'impressions' => (int) $rows->sum('impressions'),
            'engagements' => (int) $rows->sum(fn (array $r) => $r['likes'] + $r['comments'] + $r['shares']),
            'engagement_rate' => MetricMath::aggregateEngagementRate($rows->all()),
        ];
    }

    /**
     * Followers gained in [start, end), summed over channels. A daily row
     * (UTC date D) counts as the followers at the start of day D: the
     * baseline is the last row on or before start's UTC date, the result the
     * last row after it up to end. A channel with no earlier row starts from
     * its first row in the period. Null without any data.
     */
    protected function followerGrowth(CarbonImmutable $start, CarbonImmutable $end, ?int $channelId): ?int
    {
        $baselineDate = $start->utc()->toDateString();
        $lastDate = $end->subSecond()->utc()->toDateString();

        $rows = ChannelMetric::query()
            ->when($channelId !== null, fn (Builder $q) => $q->where('channel_id', $channelId))
            ->where('date', '<=', $lastDate)
            ->orderBy('date')
            ->get(['channel_id', 'date', 'followers'])
            ->groupBy('channel_id');

        $growth = null;

        foreach ($rows as $channelRows) {
            $baseline = $channelRows->filter(fn (ChannelMetric $m) => $m->date->toDateString() <= $baselineDate)->last();
            $inPeriod = $channelRows->filter(fn (ChannelMetric $m) => $m->date->toDateString() > $baselineDate);

            if ($inPeriod->isEmpty()) {
                continue;
            }

            $growth = ($growth ?? 0) + $inPeriod->last()->followers - ($baseline ?? $inPeriod->first())->followers;
        }

        return $growth;
    }

    /**
     * `change` is relative % (change_unit "percent"), or percentage points
     * (change_unit "pp") for a rate.
     *
     * @return array{value: int|float|null, previous: int|float|null, change: float|null, change_unit: string}
     */
    protected function kpi(int|float|null $value, int|float|null $previous, bool $pointChange = false): array
    {
        return [
            'value' => $value,
            'previous' => $previous,
            'change' => $pointChange
                ? MetricMath::percentagePointChange($value === null ? null : (float) $value, $previous === null ? null : (float) $previous)
                : MetricMath::percentChange($value, $previous),
            'change_unit' => $pointChange ? 'pp' : 'percent',
        ];
    }

    /**
     * One point per local day of the current period (by publish day).
     *
     * @param  Collection<int, array<string, mixed>>  $rows
     * @return array<int, array{date: string, posts: int, reach: int, impressions: int, engagement_rate: float|null}>
     */
    protected function series(DateRange $range, Collection $rows): array
    {
        $byDay = $rows->groupBy(fn (array $r) => $range->localDate($r['target']->published_at));

        return array_map(function (string $date) use ($byDay): array {
            $day = $byDay->get($date, collect());

            return [
                'date' => $date,
                'posts' => $day->count(),
                'reach' => (int) $day->sum('reach'),
                'impressions' => (int) $day->sum('impressions'),
                'engagement_rate' => MetricMath::aggregateEngagementRate($day->all()),
            ];
        }, $range->localDates());
    }

    /**
     * Best posts by their own engagement rate (ties: higher reach first).
     * Only what a client may see: no author, comments, errors or settings.
     *
     * @param  Collection<int, array<string, mixed>>  $rows
     * @return array<int, array<string, mixed>>
     */
    protected function topPosts(Collection $rows): array
    {
        return $rows
            ->map(fn (array $r) => $r + ['rate' => MetricMath::engagementRate($r['likes'], $r['comments'], $r['shares'], $r['reach'])])
            ->filter(fn (array $r) => $r['rate'] !== null)
            ->sort(fn (array $a, array $b) => [$b['rate'], $b['reach']] <=> [$a['rate'], $a['reach']])
            ->take(self::TOP_POSTS)
            ->map(function (array $r): array {
                /** @var PostTarget $target */
                $target = $r['target'];

                return [
                    'id' => $target->id,
                    'post_id' => $target->post_id,
                    'excerpt' => Str::limit(trim($target->content()), 140),
                    'platform' => $target->channel->provider->value,
                    'platform_label' => $target->channel->provider->label(),
                    'channel_name' => $target->channel->name,
                    'published_at' => $target->published_at?->toIso8601String(),
                    'reach' => $r['reach'],
                    'impressions' => $r['impressions'],
                    'engagements' => $r['likes'] + $r['comments'] + $r['shares'],
                    'engagement_rate' => $r['rate'],
                    'url' => $target->url,
                ];
            })
            ->values()
            ->all();
    }

    /**
     * @param  Collection<int, array<string, mixed>>  $rows
     * @return array<int, array<string, mixed>>
     */
    protected function platforms(Collection $rows): array
    {
        return $rows
            ->groupBy(fn (array $r) => $r['target']->channel->provider->value)
            ->map(function (Collection $group): array {
                $provider = $group->first()['target']->channel->provider;

                return [
                    'platform' => $provider->value,
                    'label' => $provider->label(),
                    'posts' => $group->count(),
                    'reach' => (int) $group->sum('reach'),
                    'impressions' => (int) $group->sum('impressions'),
                    'engagement_rate' => MetricMath::aggregateEngagementRate($group->all()),
                ];
            })
            ->sortByDesc('reach')
            ->values()
            ->all();
    }
}
