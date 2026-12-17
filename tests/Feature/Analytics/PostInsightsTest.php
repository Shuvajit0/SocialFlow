<?php

use App\Enums\MetricCheckpoint;
use App\Enums\PostStatus;
use App\Enums\SocialProvider;
use App\Models\Channel;
use App\Models\User;
use App\Models\Workspace;
use App\Services\Analytics\PostInsights;
use App\Support\CurrentWorkspace;
use Carbon\CarbonImmutable;

beforeEach(function () {
    // Wednesday 12:00 in Dhaka (UTC+6).
    $this->travelTo(CarbonImmutable::parse('2027-03-10 06:00:00', 'UTC'));

    $this->owner = User::factory()->withWorkspace()->create(['timezone' => 'Asia/Dhaka']);
    $this->workspace = $this->owner->currentWorkspace;
    $this->facebook = channelIn($this->workspace, SocialProvider::Facebook);
    $this->linkedin = channelIn($this->workspace, SocialProvider::LinkedIn);
});

/**
 * @return array<string, mixed>
 */
function insights(Workspace $workspace, ?int $channelId = null, ?SocialProvider $platform = null, string $timezone = 'Asia/Dhaka'): array
{
    return app(CurrentWorkspace::class)->runAs($workspace, fn () => app(PostInsights::class)->build($timezone, $channelId, $platform));
}

/**
 * @return array<string, mixed>
 */
function cell(array $insights, int $day, int $hour): array
{
    return collect($insights['heatmap'])->first(fn (array $c) => $c['day'] === $day && $c['hour'] === $hour);
}

it('buckets posts by weekday and hour in the user timezone, not UTC', function () {
    config(['analytics.insights.min_posts' => 1]);

    // Tuesday 13:30 UTC = Tuesday 19:30 in Dhaka.
    insightPost($this->facebook, '2027-03-02 13:30:00', ['reach' => 1000, 'likes' => 50]);
    // Monday 20:00 UTC = Tuesday 02:00 in Dhaka (next local day).
    insightPost($this->facebook, '2027-03-01 20:00:00', ['reach' => 1000, 'likes' => 10]);

    $i = insights($this->workspace);

    expect($i['heatmap'])->toHaveCount(7 * 24)
        ->and(cell($i, 2, 19))->toMatchArray(['posts' => 1, 'reach' => 1000, 'engagements' => 50, 'enough' => true])
        ->and(cell($i, 2, 13)['posts'])->toBe(0)
        ->and(cell($i, 2, 2)['posts'])->toBe(1)
        ->and(cell($i, 1, 20)['posts'])->toBe(0);

    // The same data in UTC lands in the UTC cells.
    $utc = insights($this->workspace, timezone: 'UTC');
    expect(cell($utc, 2, 13)['posts'])->toBe(1)
        ->and(cell($utc, 1, 20)['posts'])->toBe(1);
});

it('shows "not enough data" (no rate) below min_posts', function () {
    foreach (['2027-02-02 13:10', '2027-02-09 13:20'] as $at) {
        insightPost($this->facebook, $at, ['reach' => 1000, 'likes' => 40]);
    }

    $two = cell(insights($this->workspace), 2, 19);
    expect($two)->toMatchArray(['posts' => 2, 'enough' => false, 'engagement_rate' => null]);

    insightPost($this->facebook, '2027-02-16 13:30', ['reach' => 1000, 'likes' => 40]);
    $three = cell(insights($this->workspace), 2, 19);
    expect($three['enough'])->toBeTrue()
        ->and($three['engagement_rate'])->toEqualWithDelta(0.04, 1e-9);

    config(['analytics.insights.min_posts' => 4]);
    expect(cell(insights($this->workspace), 2, 19))->toMatchArray(['enough' => false, 'engagement_rate' => null]);
});

it('uses Σ engagements / Σ reach for a cell, never the average of post rates', function () {
    // 50% on 10 reach, 2% on 10,000 reach and 1% on 1,000 reach.
    insightPost($this->facebook, '2027-02-02 13:00', ['reach' => 10, 'likes' => 5]);
    insightPost($this->facebook, '2027-02-09 13:00', ['reach' => 10_000, 'likes' => 150, 'comments' => 30, 'shares' => 20]);
    insightPost($this->facebook, '2027-02-16 13:00', ['reach' => 1000, 'likes' => 10]);

    $i = insights($this->workspace);
    $rate = cell($i, 2, 19)['engagement_rate'];

    expect($rate)->toEqualWithDelta(215 / 11_010, 1e-9)
        ->and($rate)->not->toEqualWithDelta((0.5 + 0.02 + 0.01) / 3, 1e-3)
        ->and($i['engagement_rate'])->toEqualWithDelta(215 / 11_010, 1e-9);
});

it('only uses 7d snapshots: posts without one are left out, and later or earlier snapshots are ignored', function () {
    config(['analytics.insights.min_posts' => 1]);

    $withWeek = insightPost($this->facebook, '2027-02-02 13:00', ['reach' => 1000, 'likes' => 30]);
    snapshotOf($withWeek, ['reach' => 400, 'likes' => 2], MetricCheckpoint::OneDay->dueAt($withWeek->published_at), MetricCheckpoint::OneDay);
    // A later ad-hoc snapshot (no checkpoint) is not the 7d one.
    snapshotOf($withWeek, ['reach' => 5000, 'likes' => 900], now()->subHour());

    // Only 1h / 24h snapshots (for example, a post younger than a week).
    $young = insightPost($this->facebook, '2027-03-07 13:00', ['reach' => 900, 'likes' => 90], checkpoint: MetricCheckpoint::OneHour);
    snapshotOf($young, ['reach' => 1200, 'likes' => 99], MetricCheckpoint::OneDay->dueAt($young->published_at), MetricCheckpoint::OneDay);

    $i = insights($this->workspace);

    expect($i['posts'])->toBe(1)
        ->and($i['checkpoint'])->toBe('7d')
        ->and(cell($i, 2, 19))->toMatchArray(['posts' => 1, 'reach' => 1000, 'engagements' => 30])
        ->and(cell($i, 0, 19)['posts'])->toBe(0);
});

it('covers only the last 90 local days, skips drafts, and filters by channel and platform', function () {
    config(['analytics.insights.min_posts' => 1]);

    insightPost($this->facebook, '2027-02-02 13:00', ['reach' => 1000, 'likes' => 10]);
    insightPost($this->linkedin, '2027-02-02 13:00', ['reach' => 500, 'likes' => 20]);
    // Window starts 2026-12-11 00:00 Dhaka = 2026-12-10 18:00 UTC.
    insightPost($this->facebook, '2026-12-10 17:59', ['reach' => 1000, 'likes' => 10]);
    insightPost($this->facebook, '2026-12-10 18:00', ['reach' => 1000, 'likes' => 10]);
    insightPost($this->facebook, '2027-02-03 13:00', ['reach' => 1000, 'likes' => 10], status: PostStatus::Draft);

    $all = insights($this->workspace);
    expect($all)->toMatchArray(['days' => 90, 'start' => '2026-12-11', 'end' => '2027-03-10', 'posts' => 3]);

    expect(insights($this->workspace, $this->facebook->id)['posts'])->toBe(2)
        ->and(insights($this->workspace, $this->linkedin->id)['posts'])->toBe(1)
        ->and(insights($this->workspace, platform: SocialProvider::LinkedIn)['posts'])->toBe(1)
        ->and(insights($this->workspace, platform: SocialProvider::Facebook)['posts'])->toBe(2)
        ->and(insights($this->workspace, platform: SocialProvider::X)['posts'])->toBe(0);
});

it('never includes another workspace', function () {
    config(['analytics.insights.min_posts' => 1]);

    $other = User::factory()->withWorkspace()->create()->currentWorkspace;
    $otherChannel = channelIn($other, SocialProvider::Facebook);
    insightPost($otherChannel, '2027-02-02 13:00', ['reach' => 99_999, 'likes' => 9_999], ['video']);
    insightPost($this->facebook, '2027-02-02 13:00', ['reach' => 1000, 'likes' => 10]);

    $i = insights($this->workspace);
    expect($i['posts'])->toBe(1)
        ->and(cell($i, 2, 19)['reach'])->toBe(1000)
        ->and(collect($i['content_types'])->firstWhere('type', 'video')['posts'])->toBe(0);

    // Its channel id gives nothing here either.
    expect(insights($this->workspace, $otherChannel->id)['posts'])->toBe(0);
});

it('classifies and compares content types with aggregate rates', function () {
    insightPost($this->facebook, '2027-02-02 13:00', ['reach' => 1000, 'likes' => 10]);
    insightPost($this->facebook, '2027-02-03 13:00', ['reach' => 1000, 'likes' => 30]);
    insightPost($this->facebook, '2027-02-04 13:00', ['reach' => 2000, 'likes' => 60], ['image']);
    insightPost($this->facebook, '2027-02-05 13:00', ['reach' => 1000, 'likes' => 40], ['image', 'image']);
    insightPost($this->facebook, '2027-02-06 13:00', ['reach' => 4000, 'likes' => 200], ['image', 'video']);

    $types = collect(insights($this->workspace)['content_types'])->keyBy('type');

    expect($types->keys()->all())->toBe(['text', 'image', 'multiple_images', 'video'])
        ->and($types['text'])->toMatchArray(['posts' => 2, 'reach' => 2000, 'label' => 'Text only'])
        ->and($types['text']['engagement_rate'])->toEqualWithDelta(0.02, 1e-9)
        ->and($types['image'])->toMatchArray(['posts' => 1, 'reach' => 2000])
        ->and($types['multiple_images'])->toMatchArray(['posts' => 1, 'reach' => 1000])
        ->and($types['video'])->toMatchArray(['posts' => 1, 'reach' => 4000])
        ->and($types['video']['engagement_rate'])->toEqualWithDelta(0.05, 1e-9);
});

it('returns every content type even without posts', function () {
    $types = insights($this->workspace)['content_types'];

    expect($types)->toHaveCount(4)
        ->and(collect($types)->every(fn (array $t) => $t['posts'] === 0 && $t['engagement_rate'] === null))->toBeTrue();
});

/**
 * A realistic mix, every post with 1,000 reach (so the average reach is the
 * same everywhere) and an overall rate of 4%:
 * - cell A: 5 posts at 7% (Tuesday 19:00 Dhaka),
 * - cell B: 20 posts at 5.5% (Thursday 20:00),
 * - 30 posts at 2.5% in ten other hours, 3 each (never a best time).
 * Overall: (350 + 1,100 + 750) / 55,000 = 4%.
 */
function shrinkageData(Channel $channel): void
{
    $tuesday = CarbonImmutable::parse('2026-12-15 13:00', 'UTC'); // Tue 19:00 Dhaka
    $thursday = CarbonImmutable::parse('2026-12-17 14:00', 'UTC'); // Thu 20:00 Dhaka

    foreach (range(0, 4) as $w) {
        insightPost($channel, $tuesday->addWeeks($w)->toDateTimeString(), ['reach' => 1000, 'likes' => 70]);
    }

    foreach (range(0, 9) as $w) {
        foreach ([0, 5] as $minute) {
            insightPost($channel, $thursday->addWeeks($w)->addMinutes($minute)->toDateTimeString(), ['reach' => 1000, 'likes' => 55]);
        }
    }

    // Monday 06:00–15:00 Dhaka, three weeks each.
    foreach (range(0, 9) as $h) {
        foreach (range(0, 2) as $w) {
            insightPost($channel, CarbonImmutable::parse('2027-01-04 00:00', 'UTC')->addHours($h)->addWeeks($w)->toDateTimeString(), ['reach' => 1000, 'likes' => 25]);
        }
    }
}

it('ranks best times with k = 15 by default: 20 posts at 5.5% beat 5 posts at 7%', function () {
    shrinkageData($this->facebook);

    $i = insights($this->workspace);
    $best = $i['best_times'];

    expect(config('analytics.insights.prior_posts'))->toBe(15)
        ->and($i['engagement_rate'])->toEqualWithDelta(0.04, 1e-9)
        ->and($best)->toHaveCount(2)
        ->and([$best[0]['day'], $best[0]['hour'], $best[0]['posts']])->toBe([4, 20, 20])
        ->and([$best[1]['day'], $best[1]['hour'], $best[1]['posts']])->toBe([2, 19, 5])
        // (1,100 + 15 × 0.04 × 1,000) / (20,000 + 15,000) vs (350 + 600) / (5,000 + 15,000).
        ->and($best[0]['score'])->toEqualWithDelta(1700 / 35_000, 1e-9)
        ->and($best[1]['score'])->toEqualWithDelta(950 / 20_000, 1e-9)
        // The raw rates are still shown; only the order uses the score.
        ->and($best[0]['engagement_rate'])->toEqualWithDelta(0.055, 1e-9)
        ->and($best[1]['engagement_rate'])->toEqualWithDelta(0.07, 1e-9)
        ->and($best[0]['label'])->toBe('Thursday 8 PM');
});

it('ranks the 5-post cell first with k = 5', function () {
    config(['analytics.insights.prior_posts' => 5]);
    shrinkageData($this->facebook);

    $best = insights($this->workspace)['best_times'];

    expect([$best[0]['day'], $best[0]['hour'], $best[0]['posts']])->toBe([2, 19, 5])
        ->and([$best[1]['day'], $best[1]['hour'], $best[1]['posts']])->toBe([4, 20, 20])
        // (350 + 200) / 10,000 vs (1,100 + 200) / 25,000.
        ->and($best[0]['score'])->toEqualWithDelta(0.055, 1e-9)
        ->and($best[1]['score'])->toEqualWithDelta(0.052, 1e-9);
});

it('colours a 4-post cell but only lists cells with best_min_posts (5) as best times', function () {
    foreach (range(0, 3) as $w) {
        insightPost($this->facebook, CarbonImmutable::parse('2026-12-15 13:00', 'UTC')->addWeeks($w)->toDateTimeString(), ['reach' => 1000, 'likes' => 90]);
    }

    $i = insights($this->workspace);

    expect(cell($i, 2, 19))->toMatchArray(['posts' => 4, 'enough' => true])
        ->and($i['best_times'])->toBe([]);
});

it('lists at most best_times cells, best first', function () {
    // Five hours with 5 posts each, rates 1%..5%.
    foreach (range(1, 5) as $n) {
        foreach (range(0, 4) as $w) {
            insightPost($this->facebook, CarbonImmutable::parse('2026-12-14 03:00', 'UTC')->addHours($n)->addWeeks($w)->toDateTimeString(), ['reach' => 1000, 'likes' => 10 * $n]);
        }
    }

    $best = insights($this->workspace)['best_times'];

    // Monday 03:00 UTC + n hours = Monday 09:00 + n in Dhaka.
    expect($best)->toHaveCount(3)
        ->and(collect($best)->pluck('hour')->all())->toBe([14, 13, 12])
        ->and(collect($best)->pluck('day')->unique()->all())->toBe([1]);
});
