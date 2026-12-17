<?php

namespace App\Services\Analytics;

use App\Enums\MetricCheckpoint;
use App\Enums\PostStatus;
use App\Enums\PostTargetStatus;
use App\Enums\SocialProvider;
use App\Models\Channel;
use App\Models\PostMetric;
use App\Models\PostTarget;
use App\Models\TimeSlot;
use Carbon\CarbonImmutable;
use Carbon\CarbonInterface;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Collection;

/**
 * "Insights" of the analytics dashboard (docs/PLAN.md, "Analytics
 * dashboard"): the best time to post (weekday × hour heatmap in the user's
 * timezone) and the content type comparison, over the last
 * `analytics.insights.days` local days.
 *
 * Fair comparison: only each post's 7d snapshot is used, so every post is
 * compared at the same age; a post without one (too young, or skipped) is
 * left out. Rates of several posts are Σ engagements / Σ reach, never an
 * average of post rates. Every query is tenant-scoped by WorkspaceScope.
 */
class PostInsights
{
    public const CHECKPOINT = MetricCheckpoint::OneWeek;

    public const SOURCE_CHANNEL = 'channel';

    public const SOURCE_PLATFORM = 'platform';

    public const SOURCE_WORKSPACE = 'workspace';

    /**
     * @return array<string, mixed>
     */
    public function build(string $timezone, ?int $channelId = null, ?SocialProvider $platform = null, ?CarbonInterface $now = null): array
    {
        $days = (int) config('analytics.insights.days', 90);
        $minPosts = max(1, (int) config('analytics.insights.min_posts', 3));
        $range = DateRange::forDays($days, $timezone, $now);
        $rows = $this->rows($range, $channelId, $platform);

        $heatmap = $this->heatmap($rows, $minPosts);
        $rates = collect($heatmap)->where('enough', true)->pluck('engagement_rate')->filter(fn ($r) => $r !== null);

        return [
            'days' => $days,
            'timezone' => $timezone,
            'start' => $range->localDate($range->start),
            'end' => $range->localDate($range->end->subSecond()),
            'checkpoint' => self::CHECKPOINT->value,
            'min_posts' => $minPosts,
            'best_min_posts' => $this->bestMinPosts(),
            'posts' => $rows->count(),
            'engagement_rate' => MetricMath::aggregateEngagementRate($rows->all()),
            'heatmap' => $heatmap,
            'min_rate' => $rates->min(),
            'max_rate' => $rates->max(),
            'best_times' => $this->bestTimes($rows),
            'content_types' => $this->contentTypes($rows),
        ];
    }

    /**
     * Queue slot suggestions for a channel: the channel's own best times;
     * if it has fewer than `best_times` of them, those of all the
     * workspace's channels on the same platform; then of the whole
     * workspace (even if fewer). Levels are never mixed.
     *
     * @return array{source: string|null, source_label: string|null, slots: array<int, array<string, mixed>>}
     */
    public function suggestionsFor(Channel $channel, string $timezone, ?CarbonInterface $now = null): array
    {
        $wanted = $this->bestTimesCount();

        $levels = [
            self::SOURCE_CHANNEL => fn () => $this->build($timezone, $channel->id, null, $now),
            self::SOURCE_PLATFORM => fn () => $this->build($timezone, null, $channel->provider, $now),
            self::SOURCE_WORKSPACE => fn () => $this->build($timezone, null, null, $now),
        ];

        foreach ($levels as $source => $build) {
            $best = $build()['best_times'];

            if (count($best) >= $wanted || ($source === self::SOURCE_WORKSPACE && $best !== [])) {
                return [
                    'source' => $source,
                    'source_label' => match ($source) {
                        self::SOURCE_CHANNEL => 'Based on this channel',
                        self::SOURCE_PLATFORM => "Based on all {$channel->provider->label()} channels",
                        default => 'Based on all your channels',
                    },
                    'slots' => array_map(fn (array $cell) => $cell + [
                        'day_of_week' => $cell['day'],
                        'time' => sprintf('%02d:00', $cell['hour']),
                    ], $best),
                ];
            }
        }

        return ['source' => null, 'source_label' => null, 'slots' => []];
    }

    /**
     * Published, non-draft targets of the window that have a 7d snapshot,
     * with that snapshot's counters, local weekday / hour and content type.
     *
     * @return Collection<int, array{target_id: int, day: int, hour: int, type: ContentType, likes: int, comments: int, shares: int, reach: int}>
     */
    protected function rows(DateRange $range, ?int $channelId, ?SocialProvider $platform): Collection
    {
        $targets = PostTarget::query()
            ->with(['post:id,workspace_id,status', 'post.media:media.id,media.type'])
            ->where('status', PostTargetStatus::Published)
            ->where('published_at', '>=', $range->start)
            ->where('published_at', '<', $range->end)
            ->whereHas('post', fn (Builder $q) => $q->where('status', '!=', PostStatus::Draft))
            ->when($channelId !== null, fn (Builder $q) => $q->where('channel_id', $channelId))
            ->when($platform !== null, fn (Builder $q) => $q->whereHas('channel', fn (Builder $c) => $c->where('provider', $platform)))
            ->get(['id', 'workspace_id', 'post_id', 'channel_id', 'published_at']);

        if ($targets->isEmpty()) {
            return collect();
        }

        $snapshots = PostMetric::query()
            ->whereIn('post_target_id', $targets->modelKeys())
            ->where('checkpoint', self::CHECKPOINT)
            ->get(['post_target_id', 'likes', 'comments', 'shares', 'reach'])
            ->keyBy('post_target_id');

        return $targets
            ->filter(fn (PostTarget $t) => $snapshots->has($t->id))
            ->map(function (PostTarget $target) use ($snapshots, $range): array {
                $metric = $snapshots->get($target->id);
                $local = CarbonImmutable::instance($target->published_at)->setTimezone($range->timezone);

                return [
                    'target_id' => $target->id,
                    'day' => $local->dayOfWeek,
                    'hour' => $local->hour,
                    'type' => ContentType::classify($target->post->media),
                    'likes' => $metric->likes,
                    'comments' => $metric->comments,
                    'shares' => $metric->shares,
                    'reach' => $metric->reach,
                ];
            })
            ->values();
    }

    /**
     * 7 × 24 cells, Sunday (0) first. A cell with fewer than `$minPosts`
     * posts has no rate ("not enough data"), so it is never coloured.
     *
     * @param  Collection<int, array<string, mixed>>  $rows
     * @return array<int, array<string, mixed>>
     */
    protected function heatmap(Collection $rows, int $minPosts): array
    {
        $byCell = $rows->groupBy(fn (array $r) => $r['day'].':'.$r['hour']);
        $cells = [];

        for ($day = 0; $day < 7; $day++) {
            for ($hour = 0; $hour < 24; $hour++) {
                $cell = $byCell->get("{$day}:{$hour}", collect());
                $enough = $cell->count() >= $minPosts;

                $cells[] = [
                    'day' => $day,
                    'hour' => $hour,
                    'posts' => $cell->count(),
                    'reach' => (int) $cell->sum('reach'),
                    'engagements' => (int) $cell->sum(fn (array $r) => $r['likes'] + $r['comments'] + $r['shares']),
                    'engagement_rate' => $enough ? MetricMath::aggregateEngagementRate($cell->all()) : null,
                    'enough' => $enough,
                ];
            }
        }

        return $cells;
    }

    /**
     * Top cells with at least `best_min_posts` posts, ranked by the shrunk
     * rate (MetricMath::shrunkEngagementRate) toward this filter's overall
     * rate, so small lucky cells don't win. Ties: more posts first.
     *
     * @param  Collection<int, array<string, mixed>>  $rows
     * @return array<int, array<string, mixed>>
     */
    protected function bestTimes(Collection $rows): array
    {
        $overallRate = MetricMath::aggregateEngagementRate($rows->all());

        if ($overallRate === null) {
            return [];
        }

        $reached = $rows->filter(fn (array $r) => $r['reach'] > 0);
        $averageReach = $reached->isEmpty() ? 0.0 : $reached->sum('reach') / $reached->count();
        $prior = max(0, (int) config('analytics.insights.prior_posts', 15));
        $minPosts = $this->bestMinPosts();

        return $rows
            ->groupBy(fn (array $r) => $r['day'].':'.$r['hour'])
            ->filter(fn (Collection $cell) => $cell->count() >= $minPosts)
            ->map(function (Collection $cell) use ($overallRate, $averageReach, $prior): array {
                $first = $cell->first();
                $engagements = (int) $cell->sum(fn (array $r) => $r['likes'] + $r['comments'] + $r['shares']);
                $reach = (int) $cell->sum('reach');

                return [
                    'day' => $first['day'],
                    'hour' => $first['hour'],
                    'label' => self::slotLabel($first['day'], $first['hour']),
                    'posts' => $cell->count(),
                    'reach' => $reach,
                    'engagement_rate' => MetricMath::aggregateEngagementRate($cell->all()),
                    'score' => MetricMath::shrunkEngagementRate($engagements, $reach, $overallRate, $averageReach, $prior),
                ];
            })
            ->filter(fn (array $c) => $c['score'] !== null)
            ->sort(fn (array $a, array $b) => [$b['score'], $b['posts'], $a['day'], $a['hour']] <=> [$a['score'], $a['posts'], $b['day'], $b['hour']])
            ->take($this->bestTimesCount())
            ->values()
            ->all();
    }

    /**
     * All four content types, always in the same order.
     *
     * @param  Collection<int, array<string, mixed>>  $rows
     * @return array<int, array<string, mixed>>
     */
    protected function contentTypes(Collection $rows): array
    {
        $byType = $rows->groupBy(fn (array $r) => $r['type']->value);

        return array_map(function (ContentType $type) use ($byType): array {
            $group = $byType->get($type->value, collect());

            return [
                'type' => $type->value,
                'label' => $type->label(),
                'posts' => $group->count(),
                'reach' => (int) $group->sum('reach'),
                'engagements' => (int) $group->sum(fn (array $r) => $r['likes'] + $r['comments'] + $r['shares']),
                'engagement_rate' => MetricMath::aggregateEngagementRate($group->all()),
            ];
        }, ContentType::cases());
    }

    /** "Tuesday 8 PM" */
    public static function slotLabel(int $day, int $hour): string
    {
        $suffix = $hour < 12 ? 'AM' : 'PM';
        $display = $hour % 12 === 0 ? 12 : $hour % 12;

        return TimeSlot::DAYS[$day]." {$display} {$suffix}";
    }

    protected function bestMinPosts(): int
    {
        return max(1, (int) config('analytics.insights.best_min_posts', 5));
    }

    protected function bestTimesCount(): int
    {
        return max(1, (int) config('analytics.insights.best_times', 3));
    }
}
