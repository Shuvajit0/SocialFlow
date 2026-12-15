<?php

use App\Console\Commands\BackfillFakeMetrics;
use App\Enums\PostStatus;
use App\Enums\SocialProvider;
use App\Models\ChannelMetric;
use App\Models\Post;
use App\Models\PostMetric;
use App\Models\PostTarget;
use App\Models\User;
use App\Services\Analytics\AnalyticsDashboard;
use App\Services\Analytics\DateRange;
use App\Services\Analytics\MetricMath;
use App\Support\CurrentWorkspace;
use Carbon\CarbonImmutable;
use Inertia\Testing\AssertableInertia as Assert;

beforeEach(function () {
    $this->travelTo(CarbonImmutable::parse('2027-03-10 06:00:00', 'UTC'));
    $this->owner = User::factory()->withWorkspace()->create(['timezone' => 'Asia/Dhaka']);
    $this->workspace = $this->owner->currentWorkspace;
    $this->channels = collect([SocialProvider::Facebook, SocialProvider::X, SocialProvider::LinkedIn])
        ->map(fn (SocialProvider $p) => channelIn($this->workspace, $p));
});

function counts(): array
{
    return [
        'posts' => Post::acrossWorkspaces()->count(),
        'targets' => PostTarget::acrossWorkspaces()->count(),
        'post_metrics' => PostMetric::acrossWorkspaces()->count(),
        'channel_metrics' => ChannelMetric::acrossWorkspaces()->count(),
    ];
}

it('refuses to run with the live social driver and writes nothing', function () {
    config(['social.driver' => 'live']);

    $this->artisan('metrics:backfill-fake', ['--days' => 90])
        ->expectsOutputToContain('SOCIAL_DRIVER=fake')
        ->assertFailed();

    expect(counts())->toBe(['posts' => 0, 'targets' => 0, 'post_metrics' => 0, 'channel_metrics' => 0]);
});

it('refuses to run in production', function () {
    $this->app['env'] = 'production';

    $this->artisan('metrics:backfill-fake')->assertFailed();

    expect(counts()['posts'])->toBe(0);
});

it('creates daily channel metrics and published posts with their due snapshots', function () {
    $this->artisan('metrics:backfill-fake', ['--days' => 90])->assertSuccessful();

    $c = counts();
    expect($c['channel_metrics'])->toBe(3 * 91)
        // A post every 2 days per channel.
        ->and($c['posts'])->toBeGreaterThanOrEqual(3 * 44)
        ->and($c['targets'])->toBe($c['posts'])
        ->and(Post::acrossWorkspaces()->where('status', '!=', PostStatus::Published)->count())->toBe(0)
        ->and(PostTarget::acrossWorkspaces()->whereNull('external_post_id')->count())->toBe(0);

    // Only snapshots that were already due, never in the future.
    expect(PostMetric::acrossWorkspaces()->where('captured_at', '>', now())->count())->toBe(0)
        ->and(PostMetric::acrossWorkspaces()->where('workspace_id', '!=', $this->workspace->id)->count())->toBe(0);

    // Followers grow slowly.
    $facebook = ChannelMetric::acrossWorkspaces()->where('channel_id', $this->channels[0]->id)->orderBy('date')->get();
    expect($facebook->last()->followers)->toBeGreaterThan($facebook->first()->followers);
});

it('is a no-op the second time, and --fresh replaces the earlier data', function () {
    $this->artisan('metrics:backfill-fake', ['--days' => 30])->assertSuccessful();
    $first = counts();

    $this->artisan('metrics:backfill-fake', ['--days' => 30])
        ->expectsOutputToContain('already has backfilled data')
        ->assertSuccessful();
    expect(counts())->toBe($first);

    $this->artisan('metrics:backfill-fake', ['--days' => 30, '--fresh' => true])->assertSuccessful();
    expect(counts())->toBe($first);
});

it('only touches the workspace it is given', function () {
    $other = User::factory()->withWorkspace()->create()->currentWorkspace;
    channelIn($other, SocialProvider::Facebook);

    $this->artisan('metrics:backfill-fake', ['--days' => 10, '--workspace' => $other->id])->assertSuccessful();

    expect(Post::acrossWorkspaces()->where('workspace_id', $this->workspace->id)->count())->toBe(0)
        ->and(Post::acrossWorkspaces()->where('workspace_id', $other->id)->count())->toBeGreaterThan(0);
});

it('fills the dashboard, and its fair comparison stays near 0% while the naive one is clearly negative', function (int $days) {
    $this->artisan('metrics:backfill-fake', ['--days' => 180])->assertSuccessful();

    $this->actingAs($this->owner)->get(route('dashboard', ['range' => $days]))
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->where('analytics.range.days', $days)
            ->has('analytics.top_posts', 5)
            ->has('analytics.platforms', 3)
            ->where('analytics.kpis.follower_growth.value', fn ($v) => $v > 0));

    $range = DateRange::forDays($days, 'Asia/Dhaka');
    [$current, $fair, $naive] = app(CurrentWorkspace::class)->runAs($this->workspace, function () use ($range) {
        $dashboard = app(AnalyticsDashboard::class);

        return [
            $dashboard->periodTotals($range->start, $range->end, $range->now),
            $dashboard->periodTotals($range->previousStart, $range->previousEnd, $range->previousAsOf),
            $dashboard->periodTotals($range->previousStart, $range->previousEnd, $range->now),
        ];
    });

    $fairChange = MetricMath::percentChange($current['reach'], $fair['reach']);
    $naiveChange = MetricMath::percentChange($current['reach'], $naive['reach']);

    expect(abs($fairChange))->toBeLessThan(10.0)
        ->and($naiveChange)->toBeLessThan($fairChange - 3);
})->with([7, 30]);

it('gives follower growth that differs between periods, so its % change is not 0', function (int $days) {
    $this->artisan('metrics:backfill-fake', ['--days' => 180])->assertSuccessful();

    $this->actingAs($this->owner)->get(route('dashboard', ['range' => $days]))
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->where('analytics.kpis.follower_growth.value', fn ($v) => $v > 0)
            ->where('analytics.kpis.follower_growth.previous', fn ($v) => $v > 0)
            ->where('analytics.kpis.follower_growth', fn ($kpi) => $kpi['value'] !== $kpi['previous']
                && $kpi['change'] !== null && abs($kpi['change']) > 0.01));
})->with([7, 30, 90]);

it('never lets fake followers shrink, while the daily gain varies', function () {
    $provider = fakeProviderFor(SocialProvider::Facebook);
    $channel = $this->channels[0];

    $followers = collect(range(0, 120))
        ->map(fn (int $d) => $provider->channelMetricsOn($channel, now()->subDays(120 - $d))->followers);
    $gains = $followers->sliding(2)->map(fn ($pair) => $pair->last() - $pair->first())->values();

    expect($gains->min())->toBeGreaterThanOrEqual(0)
        ->and($gains->max())->toBeGreaterThan($gains->min() + 1);
});

it('marks the posts it made', function () {
    $this->artisan('metrics:backfill-fake', ['--days' => 5])->assertSuccessful();

    expect(PostTarget::acrossWorkspaces()->get()->every(fn (PostTarget $t) => ($t->settings[BackfillFakeMetrics::MARKER] ?? false) === true))->toBeTrue();
});
