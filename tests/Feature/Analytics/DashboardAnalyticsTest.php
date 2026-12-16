<?php

use App\Enums\MetricCheckpoint;
use App\Enums\PostStatus;
use App\Enums\SocialProvider;
use App\Enums\WorkspaceRole;
use App\Models\ChannelMetric;
use App\Models\Post;
use App\Models\PostComment;
use App\Models\User;
use App\Services\Analytics\AnalyticsDashboard;
use App\Services\Analytics\DateRange;
use App\Services\Analytics\MetricMath;
use App\Support\CurrentWorkspace;
use Carbon\CarbonImmutable;
use Inertia\Testing\AssertableInertia as Assert;

beforeEach(function () {
    // 12:00 in Dhaka (UTC+6).
    $this->now = CarbonImmutable::parse('2027-03-10 06:00:00', 'UTC');
    $this->travelTo($this->now);

    $this->owner = User::factory()->withWorkspace()->create(['timezone' => 'Asia/Dhaka']);
    $this->workspace = $this->owner->currentWorkspace;
    $this->facebook = channelIn($this->workspace, SocialProvider::Facebook, ['name' => 'Dhaka Bakes']);
    $this->linkedin = channelIn($this->workspace, SocialProvider::LinkedIn, ['name' => 'Dhaka Bakes Ltd']);
});

/**
 * @return array<string, mixed>
 */
function dashboardProps(User $user, array $query = []): array
{
    $props = null;

    test()->actingAs($user)->get(route('dashboard', $query))
        ->assertOk()
        ->assertInertia(function (Assert $page) use (&$props) {
            $page->component('dashboard');
            $props = $page->toArray()['props'];
        });

    return $props;
}

/**
 * A published target with one snapshot taken right away.
 */
function postWithMetrics($channel, string|CarbonImmutable $publishedAt, array $counters, PostStatus $status = PostStatus::Published)
{
    $target = publishedTarget($channel, $publishedAt, $status);
    snapshotOf($target, $counters, CarbonImmutable::parse($publishedAt)->addHour());

    return $target;
}

it('shows totals, a daily series, top posts and platforms for the range', function () {
    postWithMetrics($this->facebook, '2027-03-09 04:00', ['reach' => 1000, 'impressions' => 1500, 'likes' => 40, 'comments' => 5, 'shares' => 5]);
    postWithMetrics($this->linkedin, '2027-03-09 05:00', ['reach' => 500, 'impressions' => 600, 'likes' => 40, 'comments' => 10, 'shares' => 0]);

    $a = dashboardProps($this->owner, ['range' => 7])['analytics'];

    expect($a['range'])->toMatchArray(['days' => 7, 'start' => '2027-03-04', 'end' => '2027-03-10', 'timezone' => 'Asia/Dhaka'])
        ->and($a['kpis']['reach']['value'])->toBe(1500)
        ->and($a['kpis']['impressions']['value'])->toBe(2100)
        ->and($a['kpis']['engagement_rate']['value'])->toEqualWithDelta(100 / 1500, 1e-9)
        ->and($a['posts'])->toBe(2)
        ->and($a['series'])->toHaveCount(7)
        ->and(collect($a['series'])->firstWhere('date', '2027-03-09'))->toMatchArray(['posts' => 2, 'reach' => 1500])
        ->and(collect($a['series'])->firstWhere('date', '2027-03-08'))->toMatchArray(['posts' => 0, 'reach' => 0, 'engagement_rate' => null])
        ->and(collect($a['top_posts'])->pluck('platform')->all())->toBe(['linkedin', 'facebook'])
        ->and(collect($a['platforms'])->pluck('platform')->all())->toBe(['facebook', 'linkedin']);
});

it('uses Σ engagements / Σ reach for the KPI, the daily series and the platform rows', function () {
    // 50% on 10 reach and 2% on 10,000 reach, same day and platform.
    postWithMetrics($this->facebook, '2027-03-09 04:00', ['reach' => 10, 'likes' => 5]);
    postWithMetrics($this->facebook, '2027-03-09 05:00', ['reach' => 10_000, 'likes' => 150, 'comments' => 30, 'shares' => 20]);

    $a = dashboardProps($this->owner, ['range' => 7])['analytics'];
    $expected = 205 / 10_010; // ≈ 2.05%, not the 26% average of the two rates

    expect($a['kpis']['engagement_rate']['value'])->toEqualWithDelta($expected, 1e-9)
        ->and(collect($a['series'])->firstWhere('date', '2027-03-09')['engagement_rate'])->toEqualWithDelta($expected, 1e-9)
        ->and($a['platforms'][0]['engagement_rate'])->toEqualWithDelta($expected, 1e-9)
        // Top posts keep each post's own rate.
        ->and(collect($a['top_posts'])->pluck('engagement_rate')->all())->toEqualWithDelta([0.5, 0.02], 1e-9);
});

it('reports a null engagement rate, not 0, when nothing was reached', function () {
    postWithMetrics($this->facebook, '2027-03-09 04:00', ['reach' => 0, 'likes' => 0]);

    $a = dashboardProps($this->owner, ['range' => 7])['analytics'];

    expect($a['kpis']['engagement_rate']['value'])->toBeNull()
        ->and($a['kpis']['engagement_rate']['change'])->toBeNull()
        ->and($a['top_posts'])->toBe([])
        ->and($a['platforms'][0]['engagement_rate'])->toBeNull();
});

it('computes the % change against the previous period', function () {
    postWithMetrics($this->facebook, '2027-03-08 04:00', ['reach' => 1500, 'impressions' => 2000, 'likes' => 30]);
    // Previous 7-day period: Feb 25 – Mar 3 in Dhaka.
    postWithMetrics($this->facebook, '2027-03-01 04:00', ['reach' => 1000, 'impressions' => 2500, 'likes' => 10]);

    $k = dashboardProps($this->owner, ['range' => 7])['analytics']['kpis'];

    expect($k['reach'])->toMatchArray(['value' => 1500, 'previous' => 1000])
        ->and($k['reach']['change'])->toEqualWithDelta(50.0, 1e-9)
        ->and($k['impressions']['change'])->toEqualWithDelta(-20.0, 1e-9)
        ->and($k['reach']['change_unit'])->toBe('percent')
        ->and($k['impressions']['change_unit'])->toBe('percent')
        // Engagement rate 1% → 2%: +1 percentage point, not +100%.
        ->and($k['engagement_rate']['change_unit'])->toBe('pp')
        ->and($k['engagement_rate']['change'])->toEqualWithDelta(1.0, 1e-9)
        ->and($k['follower_growth']['change_unit'])->toBe('percent');
});

it('reports the engagement rate change in percentage points, small changes included', function () {
    postWithMetrics($this->facebook, '2027-03-08 04:00', ['reach' => 10_000, 'likes' => 357]); // 3.57%
    postWithMetrics($this->facebook, '2027-03-01 04:00', ['reach' => 10_000, 'likes' => 352]); // 3.52%

    $k = dashboardProps($this->owner, ['range' => 7])['analytics']['kpis']['engagement_rate'];

    expect($k['change'])->toEqualWithDelta(0.05, 1e-9)
        ->and($k['change_unit'])->toBe('pp');
});

it('compares the previous period as it looked range-days ago, so equal posts give ~0% change', function () {
    // Both posts follow the same curve: 100 reach at 1h, 500 at 24h, 1000 at 7d.
    $curve = fn ($target) => collect([
        [MetricCheckpoint::OneHour, 100], [MetricCheckpoint::OneDay, 500], [MetricCheckpoint::OneWeek, 1000],
    ])->each(function ($point) use ($target) {
        [$checkpoint, $reach] = $point;
        $at = $checkpoint->dueAt($target->published_at);

        if ($at->lte(now())) {
            snapshotOf($target, ['reach' => $reach, 'impressions' => $reach * 2, 'likes' => (int) ($reach / 20)], $at, $checkpoint);
        }
    });

    // Published 2 days ago (current period) and 9 days ago (same spot in the previous one).
    $curve(publishedTarget($this->facebook, $this->now->subDays(2)));
    $curve(publishedTarget($this->facebook, $this->now->subDays(9)));

    $k = dashboardProps($this->owner, ['range' => 7])['analytics']['kpis'];

    expect($k['reach'])->toMatchArray(['value' => 500, 'previous' => 500])
        ->and($k['reach']['change'])->toEqualWithDelta(0.0, 1e-9)
        ->and($k['impressions']['change'])->toEqualWithDelta(0.0, 1e-9)
        ->and($k['engagement_rate']['change'])->toEqualWithDelta(0.0, 1e-9);

    // The old logic (previous period read as of now) would compare a 2-day-old
    // post with a fully grown 9-day-old one and report −50%.
    $range = DateRange::forDays(7, 'Asia/Dhaka');
    $naive = app(CurrentWorkspace::class)->runAs($this->workspace, fn () => app(AnalyticsDashboard::class)
        ->periodTotals($range->previousStart, $range->previousEnd, $range->now));

    expect($naive['reach'])->toBe(1000)
        ->and(MetricMath::percentChange($k['reach']['value'], $naive['reach']))->toEqualWithDelta(-50.0, 1e-9);
});

it('cuts the range at local midnight in the user timezone (Asia/Dhaka)', function () {
    // The 7-day range starts on Mar 4 00:00 in Dhaka = Mar 3 18:00 UTC.
    postWithMetrics($this->facebook, '2027-03-03 17:59:59', ['reach' => 111]);
    $inside = postWithMetrics($this->facebook, '2027-03-03 18:00:00', ['reach' => 222]);
    // The previous range starts on Feb 25 00:00 in Dhaka = Feb 24 18:00 UTC.
    postWithMetrics($this->facebook, '2027-02-24 17:59:59', ['reach' => 444]);
    postWithMetrics($this->facebook, '2027-02-24 18:00:00', ['reach' => 888]);

    $a = dashboardProps($this->owner, ['range' => 7])['analytics'];

    expect($a['range']['start'])->toBe('2027-03-04')
        ->and($a['range']['previous_start'])->toBe('2027-02-25')
        ->and($a['range']['previous_end'])->toBe('2027-03-03')
        ->and($a['kpis']['reach']['value'])->toBe(222)
        ->and($a['series'][0])->toMatchArray(['date' => '2027-03-04', 'posts' => 1, 'reach' => 222])
        ->and(collect($a['top_posts'])->pluck('id')->all())->toBe([$inside->id])
        // The 111 post was first measured after "now − 7 days", so the fair
        // comparison doesn't count its reach yet...
        ->and($a['kpis']['reach']['previous'])->toBe(888);

    // ...but 17:59:59 UTC is still Mar 3 in Dhaka: it belongs to the previous period.
    $range = DateRange::forDays(7, 'Asia/Dhaka');
    $previous = app(CurrentWorkspace::class)->runAs($this->workspace, fn () => app(AnalyticsDashboard::class)
        ->periodTotals($range->previousStart, $range->previousEnd, $range->now));
    expect($previous)->toMatchArray(['posts' => 2, 'reach' => 111 + 888]);

    // The same data for a UTC user: both Mar 3 posts fall before the range.
    $this->owner->update(['timezone' => 'UTC']);
    expect(dashboardProps($this->owner, ['range' => 7])['analytics']['kpis']['reach']['value'])->toBe(0);
});

it('sums follower growth per channel over the range', function () {
    foreach (['2027-03-03' => 1000, '2027-03-05' => 1010, '2027-03-10' => 1050] as $date => $followers) {
        ChannelMetric::factory()->create(['channel_id' => $this->facebook->id, 'date' => $date, 'followers' => $followers]);
    }
    foreach (['2027-02-25' => 200, '2027-03-03' => 230, '2027-03-09' => 260] as $date => $followers) {
        ChannelMetric::factory()->create(['channel_id' => $this->linkedin->id, 'date' => $date, 'followers' => $followers]);
    }

    $k = dashboardProps($this->owner, ['range' => 7])['analytics']['kpis']['follower_growth'];

    // The range starts Mar 3 18:00 UTC: the baseline is each channel's row of
    // Mar 3 (or earlier). Facebook +50, LinkedIn +30.
    expect($k['value'])->toBe(80)
        ->and($k['previous'])->toBe(30)
        ->and($k['change'])->toEqualWithDelta((80 - 30) / 30 * 100, 1e-9);

    $only = dashboardProps($this->owner, ['range' => 7, 'channel' => $this->linkedin->id])['analytics'];
    expect($only['kpis']['follower_growth']['value'])->toBe(30);
});

it('gives a non-zero follower % change when the two periods grew differently', function () {
    // Previous period (Feb 25 – Mar 3): +20. Current (Mar 4 – Mar 10): +50.
    foreach (['2027-02-24' => 1000, '2027-02-28' => 1012, '2027-03-03' => 1020, '2027-03-07' => 1045, '2027-03-10' => 1070] as $date => $followers) {
        ChannelMetric::factory()->create(['channel_id' => $this->facebook->id, 'date' => $date, 'followers' => $followers]);
    }

    $k = dashboardProps($this->owner, ['range' => 7])['analytics']['kpis']['follower_growth'];

    expect($k['value'])->toBe(50)
        ->and($k['previous'])->toBe(20)
        ->and($k['change'])->toEqualWithDelta(150.0, 1e-9)
        ->and($k['change'])->not->toBe(0.0);
});

it('filters by channel', function () {
    postWithMetrics($this->facebook, '2027-03-09 04:00', ['reach' => 1000]);
    postWithMetrics($this->linkedin, '2027-03-09 05:00', ['reach' => 300]);

    $props = dashboardProps($this->owner, ['range' => 30, 'channel' => $this->linkedin->id]);

    expect($props['filters'])->toBe(['range' => 30, 'channel' => $this->linkedin->id, 'platform' => null])
        ->and($props['analytics']['kpis']['reach']['value'])->toBe(300)
        ->and(collect($props['channels'])->pluck('name')->all())->toBe(['Dhaka Bakes', 'Dhaka Bakes Ltd']);
});

it('defaults to 30 days and rejects other ranges', function () {
    expect(dashboardProps($this->owner)['filters']['range'])->toBe(30);

    $this->actingAs($this->owner)->get(route('dashboard', ['range' => 14]))->assertSessionHasErrors('range');
});

it('never shows another workspace\'s metrics or channels', function () {
    $other = User::factory()->withWorkspace()->create(['timezone' => 'Asia/Dhaka']);
    $otherChannel = channelIn($other->currentWorkspace, SocialProvider::Facebook, ['name' => 'Someone Else']);
    postWithMetrics($otherChannel, '2027-03-09 04:00', ['reach' => 99_999, 'likes' => 9_999]);
    ChannelMetric::factory()->create(['channel_id' => $otherChannel->id, 'date' => '2027-03-01', 'followers' => 1]);
    ChannelMetric::factory()->create(['channel_id' => $otherChannel->id, 'date' => '2027-03-09', 'followers' => 50_000]);
    postWithMetrics($this->facebook, '2027-03-09 04:00', ['reach' => 100]);

    $props = dashboardProps($this->owner, ['range' => 7]);

    expect($props['analytics']['kpis']['reach']['value'])->toBe(100)
        ->and($props['analytics']['kpis']['follower_growth']['value'])->toBeNull()
        ->and($props['analytics']['posts'])->toBe(1)
        ->and(collect($props['channels'])->pluck('name')->all())->not->toContain('Someone Else')
        ->and(json_encode($props))->not->toContain('99999');

    $this->actingAs($this->owner)->get(route('dashboard', ['channel' => $otherChannel->id]))->assertNotFound();
});

it('lets clients see analytics, without drafts or internal data', function () {
    $client = memberOf($this->workspace, WorkspaceRole::Client);
    $published = postWithMetrics($this->facebook, '2027-03-09 04:00', ['reach' => 1000, 'likes' => 50]);
    // A target somehow published from a post now back in draft: never shown.
    $draft = postWithMetrics($this->facebook, '2027-03-09 05:00', ['reach' => 777_777, 'likes' => 700_000], PostStatus::Draft);
    Post::acrossWorkspaces()->whereKey($draft->post_id)->update(['content' => 'SECRET DRAFT TEXT']);
    app(CurrentWorkspace::class)->runAs($this->workspace, fn () => PostComment::query()->create([
        'post_id' => $published->post_id,
        'user_id' => $this->owner->id,
        'body' => 'INTERNAL NOTE for the team',
        'internal' => true,
    ]));

    $props = dashboardProps($client, ['range' => 7]);
    $json = json_encode($props);

    expect($props['analytics']['kpis']['reach']['value'])->toBe(1000)
        ->and($props['analytics']['top_posts'])->toHaveCount(1)
        ->and(array_keys($props['analytics']['top_posts'][0]))->toEqualCanonicalizing([
            'id', 'post_id', 'excerpt', 'platform', 'platform_label', 'channel_name',
            'published_at', 'reach', 'impressions', 'engagements', 'engagement_rate', 'url',
        ])
        ->and($json)->not->toContain('SECRET DRAFT TEXT')
        ->and($json)->not->toContain('777777')
        ->and($json)->not->toContain('INTERNAL NOTE')
        ->and($json)->not->toContain('access_token')
        ->and($json)->not->toContain('author');

    // The top post links to a page the client can open.
    $this->actingAs($client)->get(route('posts.show', $published->post_id))->assertOk();
});

it('hides draft posts from the owner\'s analytics too', function () {
    postWithMetrics($this->facebook, '2027-03-09 05:00', ['reach' => 500], PostStatus::Draft);

    expect(dashboardProps($this->owner, ['range' => 7])['analytics']['posts'])->toBe(0);
});

it('adds insights for the last 90 days with 7d snapshots, independent of the range', function () {
    $target = publishedTarget($this->facebook, '2027-01-12 13:00');
    snapshotOf($target, ['reach' => 1000, 'likes' => 50], MetricCheckpoint::OneWeek->dueAt($target->published_at), MetricCheckpoint::OneWeek);

    foreach ([7, 30] as $range) {
        $props = dashboardProps($this->owner, ['range' => $range]);

        expect($props['insights'])->toMatchArray(['days' => 90, 'timezone' => 'Asia/Dhaka', 'checkpoint' => '7d', 'posts' => 1, 'min_posts' => 3])
            ->and($props['insights']['heatmap'])->toHaveCount(168)
            ->and($props['insights']['content_types'])->toHaveCount(4);
    }

    $props = dashboardProps($this->owner);
    expect($props['platforms'])->toBe([
        ['value' => 'facebook', 'label' => 'Facebook'],
        ['value' => 'linkedin', 'label' => 'LinkedIn'],
    ])->and($props['filters']['platform'])->toBeNull();
});

it('filters insights by platform and channel', function () {
    foreach ([$this->facebook, $this->linkedin] as $channel) {
        $target = publishedTarget($channel, '2027-01-12 13:00');
        snapshotOf($target, ['reach' => 1000, 'likes' => 50], MetricCheckpoint::OneWeek->dueAt($target->published_at), MetricCheckpoint::OneWeek);
    }

    expect(dashboardProps($this->owner)['insights']['posts'])->toBe(2)
        ->and(dashboardProps($this->owner, ['platform' => 'linkedin'])['insights']['posts'])->toBe(1)
        ->and(dashboardProps($this->owner, ['platform' => 'linkedin'])['filters']['platform'])->toBe('linkedin')
        ->and(dashboardProps($this->owner, ['channel' => $this->facebook->id])['insights']['posts'])->toBe(1)
        // The KPI section ignores the platform filter.
        ->and(dashboardProps($this->owner, ['platform' => 'linkedin', 'range' => 90])['analytics']['posts'])->toBe(2);
});

it('shows insights to a client, and rejects an unknown platform', function () {
    $client = memberOf($this->workspace, WorkspaceRole::Client);

    expect(dashboardProps($client))->toHaveKey('insights');

    $this->actingAs($this->owner)->get(route('dashboard', ['platform' => 'myspace']))->assertSessionHasErrors('platform');
});
