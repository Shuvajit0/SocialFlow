<?php

namespace App\Services\Agent;

use App\Models\BrandExample;
use App\Models\Channel;
use App\Services\Analytics\AnalyticsDashboard;
use App\Services\Analytics\MetricMath;
use Carbon\CarbonImmutable;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/**
 * Each channel's best posts as style examples for the AI (docs/PLAN.md,
 * "Brand examples"). Picked by engagement rate (engagement / reach), never
 * raw likes, so a big audience doesn't win by size; per channel, because a
 * LinkedIn post would spoil X's style.
 *
 * - auto rows are replaced on refresh (weekly, after metrics sync);
 * - pinned and manual (pasted) rows are never touched by a refresh;
 * - excluded rows stay excluded and are never picked again.
 *
 * Call with the channel's workspace as CurrentWorkspace.
 */
class BrandExamples
{
    public const PER_CHANNEL = 10;

    public const MAX_MANUAL = 5;

    public const WINDOW_DAYS = 90;

    public function __construct(protected AnalyticsDashboard $dashboard) {}

    /**
     * Rebuild the channel's auto examples. Returns how many there are now.
     */
    public function refresh(Channel $channel, ?CarbonImmutable $now = null): int
    {
        $now ??= CarbonImmutable::now();

        $existing = BrandExample::query()->where('channel_id', $channel->id)->get();
        $kept = $existing->filter(fn (BrandExample $e) => ! $e->excluded && $e->source !== BrandExample::SOURCE_AUTO);
        $skipTargets = $existing
            ->filter(fn (BrandExample $e) => $e->excluded || $e->source !== BrandExample::SOURCE_AUTO)
            ->pluck('post_target_id')
            ->filter()
            ->all();

        $slots = max(0, self::PER_CHANNEL - $kept->count());

        $targets = $this->dashboard->targetsQuery($now->subDays(self::WINDOW_DAYS), $now->addSecond(), $channel->id)->get();

        $picked = $this->dashboard->withMetrics($targets, $now)
            ->reject(fn (array $r) => in_array($r['target']->id, $skipTargets, true))
            ->map(fn (array $r) => $r + ['rate' => MetricMath::engagementRate($r['likes'], $r['comments'], $r['shares'], $r['reach'])])
            ->filter(fn (array $r) => $r['rate'] !== null && trim($r['target']->content()) !== '')
            ->sort(fn (array $a, array $b) => [$b['rate'], $b['reach']] <=> [$a['rate'], $a['reach']])
            ->take($slots)
            ->values();

        DB::transaction(function () use ($channel, $picked): void {
            BrandExample::query()
                ->where('channel_id', $channel->id)
                ->where('source', BrandExample::SOURCE_AUTO)
                ->where('excluded', false)
                ->delete();

            foreach ($picked as $row) {
                $example = new BrandExample([
                    'channel_id' => $channel->id,
                    'post_target_id' => $row['target']->id,
                    'content_snapshot' => trim($row['target']->content()),
                    'engagement_rate' => round($row['rate'], 6),
                    'source' => BrandExample::SOURCE_AUTO,
                    'excluded' => false,
                ]);
                $example->workspace_id = $channel->workspace_id;
                $example->save();
            }
        });

        return $kept->count() + $picked->count();
    }

    /**
     * What the agent sees: pinned and manual first, then auto by rate.
     *
     * @return Collection<int, BrandExample>
     */
    public function forChannel(Channel $channel, int $limit = self::PER_CHANNEL): Collection
    {
        return BrandExample::query()
            ->where('channel_id', $channel->id)
            ->where('excluded', false)
            ->get()
            ->sortBy(fn (BrandExample $e) => [
                $e->source === BrandExample::SOURCE_AUTO ? 1 : 0,
                -1 * (float) ($e->engagement_rate ?? 0),
                $e->id,
            ])
            ->take($limit)
            ->values();
    }

    public function pin(BrandExample $example): void
    {
        $example->forceFill(['source' => BrandExample::SOURCE_PINNED, 'excluded' => false])->save();
    }

    /**
     * Pinned back to auto (it may drop out at the next refresh).
     */
    public function unpin(BrandExample $example): void
    {
        if ($example->source === BrandExample::SOURCE_PINNED) {
            $example->forceFill(['source' => BrandExample::SOURCE_AUTO])->save();
        }
    }

    /**
     * Never use this post as an example; a manual example is deleted.
     */
    public function exclude(BrandExample $example): void
    {
        if ($example->source === BrandExample::SOURCE_MANUAL || $example->post_target_id === null) {
            $example->delete();

            return;
        }

        $example->forceFill(['excluded' => true, 'source' => BrandExample::SOURCE_AUTO])->save();
    }

    public function include(BrandExample $example): void
    {
        $example->forceFill(['excluded' => false])->save();
    }

    public function addManual(Channel $channel, string $text): BrandExample
    {
        $example = new BrandExample([
            'channel_id' => $channel->id,
            'post_target_id' => null,
            'content_snapshot' => trim($text),
            'engagement_rate' => null,
            'source' => BrandExample::SOURCE_MANUAL,
            'excluded' => false,
        ]);
        $example->workspace_id = $channel->workspace_id;
        $example->save();

        return $example;
    }

    public function manualCount(Channel $channel): int
    {
        return BrandExample::query()->where('channel_id', $channel->id)->where('source', BrandExample::SOURCE_MANUAL)->count();
    }
}
