<?php

use App\Enums\ChannelStatus;
use App\Enums\MetricCheckpoint;
use App\Enums\SocialProvider;
use App\Events\ChannelNeedsReconnect;
use App\Jobs\SyncChannelMetrics;
use App\Jobs\SyncPostMetrics;
use App\Models\Channel;
use App\Models\ChannelMetric;
use App\Models\PostMetric;
use App\Models\PostTarget;
use App\Models\Workspace;
use App\Services\Social\Data\PostMetrics;
use App\Services\Social\FakeProvider;
use App\Services\Social\FakeProviderState;
use Carbon\CarbonImmutable;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Event;

beforeEach(function () {
    $this->publishedAt = CarbonImmutable::parse('2027-03-01 10:00:00', 'UTC');
    $this->travelTo($this->publishedAt);
    $this->workspace = Workspace::factory()->create(['plan' => 'pro']);
    $this->channel = channelIn($this->workspace, SocialProvider::Facebook);
    $this->target = publishedTarget($this->channel, $this->publishedAt);
});

afterEach(fn () => useProviders(null));

function runSync(SyncPostMetrics|SyncChannelMetrics $job): SyncPostMetrics|SyncChannelMetrics
{
    $job->withFakeQueueInteractions();
    app()->call([$job, 'handle']);

    return $job;
}

function snapshots(): Collection
{
    return PostMetric::acrossWorkspaces()->orderBy('id')->get();
}

it('stores the snapshot under bucket_at = published_at + checkpoint', function () {
    $this->travelTo($this->publishedAt->addHour()->addMinutes(7));

    runSync(new SyncPostMetrics($this->target->id, MetricCheckpoint::OneHour));

    $row = snapshots()->sole();
    expect($row->workspace_id)->toBe($this->workspace->id)
        ->and($row->channel_id)->toBe($this->channel->id)
        ->and($row->checkpoint)->toBe(MetricCheckpoint::OneHour)
        ->and($row->bucket_at->toDateTimeString())->toBe('2027-03-01 11:00:00')
        ->and($row->captured_at->toDateTimeString())->toBe('2027-03-01 11:07:00')
        ->and($row->reach)->toBeGreaterThan(0);
});

it('never stores a duplicate snapshot for the same checkpoint', function () {
    $this->travelTo($this->publishedAt->addHour());
    runSync(new SyncPostMetrics($this->target->id, MetricCheckpoint::OneHour));

    // A retry or a second dispatch, later.
    $this->travelTo($this->publishedAt->addHour()->addMinutes(20));
    runSync(new SyncPostMetrics($this->target->id, MetricCheckpoint::OneHour));

    $row = snapshots()->sole();
    expect($row->bucket_at->toDateTimeString())->toBe('2027-03-01 11:00:00')
        ->and($row->captured_at->toDateTimeString())->toBe('2027-03-01 11:20:00');

    // The database enforces it as well.
    expect(fn () => snapshotOf($this->target, ['reach' => 1], $this->publishedAt->addHour()))
        ->toThrow(UniqueConstraintViolationException::class);
});

it('releases on a rate limit and lands in the same bucket when it retries', function () {
    useProviders(fn (SocialProvider $p) => fakeProviderFor($p, ['rate_limit' => 1.0]));
    $this->travelTo($this->publishedAt->addHour());

    $job = runSync(new SyncPostMetrics($this->target->id, MetricCheckpoint::OneHour));

    $job->assertReleased(delay: (int) config('social.fake.rate_limit_retry_after'));
    expect(snapshots())->toBeEmpty();

    useProviders(null);
    $this->travelTo($this->publishedAt->addHour()->addMinutes(2));
    runSync(new SyncPostMetrics($this->target->id, MetricCheckpoint::OneHour));
    runSync(new SyncPostMetrics($this->target->id, MetricCheckpoint::OneHour));

    expect(snapshots()->sole()->bucket_at->toDateTimeString())->toBe('2027-03-01 11:00:00');
});

it('marks the channel for reconnect once when the token is expired', function () {
    Event::fake([ChannelNeedsReconnect::class]);
    useProviders(fn (SocialProvider $p) => fakeProviderFor($p, ['token_expired' => 1.0]));
    $other = publishedTarget($this->channel, $this->publishedAt);
    $this->travelTo($this->publishedAt->addHour());

    $job = runSync(new SyncPostMetrics($this->target->id, MetricCheckpoint::OneHour));
    runSync(new SyncPostMetrics($other->id, MetricCheckpoint::OneHour));

    $job->assertNotReleased();
    expect(Channel::acrossWorkspaces()->find($this->channel->id)->status)->toBe(ChannelStatus::NeedsReconnect)
        ->and(snapshots())->toBeEmpty();
    Event::assertDispatchedTimes(ChannelNeedsReconnect::class, 1);
});

it('backs off on other errors and gives up after the max retries', function () {
    useProviders(fn (SocialProvider $p) => new class($p, config('social.fake'), app(FakeProviderState::class)) extends FakeProvider
    {
        public function fetchAnalytics(PostTarget $target): PostMetrics
        {
            throw new RuntimeException('Platform returned 500.');
        }
    });
    $this->travelTo($this->publishedAt->addHour());

    runSync(new SyncPostMetrics($this->target->id, MetricCheckpoint::OneHour))->assertReleased(delay: 60);

    $last = (new SyncPostMetrics($this->target->id, MetricCheckpoint::OneHour))->withFakeQueueInteractions();
    $last->job->attempts = 4;
    app()->call([$last, 'handle']);
    $last->assertNotReleased()->assertNotFailed();
});

it('refreshes an expiring token before reading metrics', function () {
    $this->channel->forceFill(['token_expires_at' => now()->subMinute()])->save();
    $this->travelTo($this->publishedAt->addHour());

    runSync(new SyncPostMetrics($this->target->id, MetricCheckpoint::OneHour));

    expect(fakeState()->refreshCount($this->channel->id))->toBe(1)
        ->and(snapshots())->toHaveCount(1);
});

it('skips targets that are not published and inactive channels', function () {
    $this->channel->markNeedsReconnect();
    $this->travelTo($this->publishedAt->addHour());

    runSync(new SyncPostMetrics($this->target->id, MetricCheckpoint::OneHour));
    runSync(new SyncChannelMetrics($this->channel->id));

    expect(snapshots())->toBeEmpty()
        ->and(ChannelMetric::acrossWorkspaces()->count())->toBe(0);
});

it('gets fake post metrics that only grow from 1h to 24h to 7d', function () {
    $reach = [];

    foreach (MetricCheckpoint::cases() as $checkpoint) {
        $this->travelTo($checkpoint->dueAt($this->publishedAt));
        runSync(new SyncPostMetrics($this->target->id, $checkpoint));
    }

    $rows = snapshots();
    expect($rows)->toHaveCount(3);

    foreach (['reach', 'impressions', 'likes'] as $counter) {
        $values = $rows->pluck($counter)->all();
        expect($values)->toBe(collect($values)->sort()->values()->all())
            ->and($values[2])->toBeGreaterThan($values[0]);
    }
});

it('stores one channel_metrics row per day with slowly growing followers', function () {
    $this->travelTo(CarbonImmutable::parse('2027-03-10 02:15', 'UTC'));
    runSync(new SyncChannelMetrics($this->channel->id));
    $this->travelTo(CarbonImmutable::parse('2027-03-10 18:00', 'UTC'));
    runSync(new SyncChannelMetrics($this->channel->id));

    $first = ChannelMetric::acrossWorkspaces()->sole();
    expect($first->date->toDateString())->toBe('2027-03-10')
        ->and($first->workspace_id)->toBe($this->workspace->id);

    $this->travelTo(CarbonImmutable::parse('2027-04-09 02:15', 'UTC'));
    runSync(new SyncChannelMetrics($this->channel->id));

    $rows = ChannelMetric::acrossWorkspaces()->orderBy('date')->get();
    $growth = $rows[1]->followers - $rows[0]->followers;

    expect($rows)->toHaveCount(2)
        ->and($growth)->toBeGreaterThan(0)
        // Slowly: at most 0.5% of the base per day over 30 days.
        ->and($growth / $rows[0]->followers)->toBeLessThan(0.16);
});
