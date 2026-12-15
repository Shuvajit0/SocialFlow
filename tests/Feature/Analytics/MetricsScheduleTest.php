<?php

use App\Enums\MetricCheckpoint;
use App\Enums\SocialProvider;
use App\Jobs\SyncChannelMetrics;
use App\Jobs\SyncPostMetrics;
use App\Models\ChannelMetric;
use App\Models\Workspace;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\Queue;

beforeEach(function () {
    Queue::fake();
    $this->publishedAt = CarbonImmutable::parse('2027-03-01 10:00:00', 'UTC');
    $this->travelTo($this->publishedAt);
    $this->workspace = Workspace::factory()->create(['plan' => 'pro']);
    $this->facebook = channelIn($this->workspace, SocialProvider::Facebook);
    $this->x = channelIn($this->workspace, SocialProvider::X);
});

function dispatchDue(): void
{
    test()->artisan('metrics:dispatch-due')->assertSuccessful();
}

function pushedCheckpoints(int $targetId): array
{
    return Queue::pushed(SyncPostMetrics::class, fn (SyncPostMetrics $job) => $job->targetId === $targetId)
        ->map(fn (SyncPostMetrics $job) => $job->checkpoint->value)
        ->values()
        ->all();
}

it('takes snapshots 1h, 24h and 7d after published_at, on the provider metrics queue', function () {
    $target = publishedTarget($this->facebook, $this->publishedAt);

    $this->travelTo($this->publishedAt->addMinutes(59));
    dispatchDue();
    Queue::assertNothingPushed();

    $this->travelTo($this->publishedAt->addHour());
    dispatchDue();
    expect(pushedCheckpoints($target->id))->toBe(['1h']);
    Queue::assertPushedOn('metrics-facebook', SyncPostMetrics::class);
    snapshotOf($target, ['reach' => 10], now(), MetricCheckpoint::OneHour);

    $this->travelTo($this->publishedAt->addHours(23)->addMinutes(59));
    Queue::fake();
    dispatchDue();
    Queue::assertNothingPushed();

    $this->travelTo($this->publishedAt->addDay());
    dispatchDue();
    expect(pushedCheckpoints($target->id))->toBe(['24h']);
    snapshotOf($target, ['reach' => 20], now(), MetricCheckpoint::OneDay);

    $this->travelTo($this->publishedAt->addDays(7)->subMinute());
    Queue::fake();
    dispatchDue();
    Queue::assertNothingPushed();

    $this->travelTo($this->publishedAt->addDays(7));
    dispatchDue();
    expect(pushedCheckpoints($target->id))->toBe(['7d']);
    snapshotOf($target, ['reach' => 30], now(), MetricCheckpoint::OneWeek);

    // Every checkpoint taken: nothing more, ever.
    $this->travelTo($this->publishedAt->addDays(8));
    Queue::fake();
    dispatchDue();
    Queue::assertNothingPushed();
});

it('reads only the checkpoints the plan allows, with a smaller set for X', function () {
    $facebook = publishedTarget($this->facebook, $this->publishedAt);
    $x = publishedTarget($this->x, $this->publishedAt);

    // Pro: X is read at 24h and 7d only (X API reads cost money).
    $this->travelTo($this->publishedAt->addHour());
    dispatchDue();
    expect(pushedCheckpoints($facebook->id))->toBe(['1h'])
        ->and(pushedCheckpoints($x->id))->toBe([]);

    $this->travelTo($this->publishedAt->addDay());
    Queue::fake();
    dispatchDue();
    expect(pushedCheckpoints($x->id))->toBe(['24h']);
    Queue::assertPushedOn('metrics-x', SyncPostMetrics::class);

    // Free: no 1h snapshot; X only at 7d.
    $this->workspace->update(['plan' => 'free']);
    $this->travelTo($this->publishedAt->addHour());
    Queue::fake();
    dispatchDue();
    Queue::assertNothingPushed();

    $this->travelTo($this->publishedAt->addDay());
    Queue::fake();
    dispatchDue();
    expect(pushedCheckpoints($facebook->id))->toBe(['24h'])
        ->and(pushedCheckpoints($x->id))->toBe([]);
});

it('reads the plan limits from config/plans.php', function () {
    config(['plans.plans.pro.metrics.post_checkpoints' => ['7d']]);
    $target = publishedTarget($this->facebook, $this->publishedAt);

    $this->travelTo($this->publishedAt->addDay());
    dispatchDue();
    Queue::assertNothingPushed();

    $this->travelTo($this->publishedAt->addDays(7));
    dispatchDue();
    expect(pushedCheckpoints($target->id))->toBe(['7d']);
});

it('skips checkpoints overdue by more than the grace window', function () {
    $target = publishedTarget($this->facebook, $this->publishedAt);

    // 10 days later: 1h, 24h and 7d are all more than 48h overdue.
    $this->travelTo($this->publishedAt->addDays(10));
    dispatchDue();
    Queue::assertNothingPushed();

    // 8 days later: only 7d is within the window.
    $this->travelTo($this->publishedAt->addDays(8));
    dispatchDue();
    expect(pushedCheckpoints($target->id))->toBe(['7d']);
});

it('skips targets that are not published or whose channel needs a reconnect', function () {
    $unpublished = publishedTarget($this->facebook, $this->publishedAt);
    $unpublished->forceFill(['status' => 'failed'])->save();
    $broken = channelIn($this->workspace, SocialProvider::LinkedIn, ['status' => 'needs_reconnect']);
    publishedTarget($broken, $this->publishedAt);

    $this->travelTo($this->publishedAt->addHour());
    dispatchDue();

    Queue::assertNothingPushed();
});

it('does not queue the same checkpoint twice while a job is pending', function () {
    $target = publishedTarget($this->facebook, $this->publishedAt);

    $this->travelTo($this->publishedAt->addHour());
    dispatchDue();
    dispatchDue();

    expect(pushedCheckpoints($target->id))->toBe(['1h']);
});

it('queues the channel sync daily, and X only as often as the plan allows', function () {
    $this->travelTo(CarbonImmutable::parse('2027-03-10 02:15', 'UTC'));

    $this->artisan('metrics:sync-channels')->assertSuccessful();
    Queue::assertPushedOn('metrics-facebook', SyncChannelMetrics::class, fn ($job) => $job->channelId === $this->facebook->id);
    Queue::assertPushedOn('metrics-x', SyncChannelMetrics::class, fn ($job) => $job->channelId === $this->x->id);

    // Pretend both ran today.
    foreach ([$this->facebook, $this->x] as $channel) {
        ChannelMetric::factory()->create(['channel_id' => $channel->id, 'date' => '2027-03-10']);
    }

    $synced = function (string $day): array {
        $this->travelTo(CarbonImmutable::parse($day.' 02:15', 'UTC'));
        Queue::fake();
        $this->artisan('metrics:sync-channels')->assertSuccessful();

        return Queue::pushed(SyncChannelMetrics::class)->map->channelId->sort()->values()->all();
    };

    // Pro: X every 3 days.
    expect($synced('2027-03-10'))->toBe([])
        ->and($synced('2027-03-11'))->toBe([$this->facebook->id])
        ->and($synced('2027-03-12'))->toBe([$this->facebook->id])
        ->and($synced('2027-03-13'))->toBe([$this->facebook->id, $this->x->id]);
});
