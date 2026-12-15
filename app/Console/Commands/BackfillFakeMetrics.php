<?php

namespace App\Console\Commands;

use App\Enums\ChannelStatus;
use App\Enums\MetricCheckpoint;
use App\Enums\PostStatus;
use App\Enums\PostTargetStatus;
use App\Models\Channel;
use App\Models\ChannelMetric;
use App\Models\Post;
use App\Models\PostMetric;
use App\Models\PostTarget;
use App\Models\Workspace;
use App\Services\Social\FakeProvider;
use App\Services\Social\SocialProviderManager;
use App\Support\CurrentWorkspace;
use Carbon\CarbonImmutable;
use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;

/**
 * Fills dev / e2e databases with analytics history, so the dashboard has
 * something to show: daily channel metrics and a published post every two
 * days per channel, each with its due 1h / 24h / 7d snapshots. All numbers
 * come from FakeProvider (deterministic per channel / target).
 *
 * Only runs with SOCIAL_DRIVER=fake, never in production: it writes fake
 * published posts into the workspace.
 */
#[Signature('metrics:backfill-fake {--days=90 : How many days of history} {--workspace= : Only this workspace id} {--fresh : Replace earlier backfilled posts}')]
#[Description('Create fake analytics history (SOCIAL_DRIVER=fake only)')]
class BackfillFakeMetrics extends Command
{
    /** Marker in post_targets.settings of every post this command made. */
    public const MARKER = 'fake_backfill';

    /** One post per channel every this many days. */
    protected const POST_EVERY_DAYS = 2;

    protected const CONTENT = [
        'Fresh out of the oven this morning. Come early, they go fast!',
        'Behind the scenes: our team prepping for the weekend rush.',
        'Customer favourite is back on the menu this week.',
        'Thank you for 5 years of support. Here is to many more!',
        'আজকের বিশেষ অফার: সব পণ্যে ১৫% ছাড়।',
        'New flavour alert. Tell us what you think in the comments.',
        'How we source our ingredients, in 60 seconds.',
        'Weekend opening hours: 8am to 10pm.',
        'Meet the team: our head baker shares her favourite recipe.',
        'Tag a friend who needs a treat today.',
        'Rainy day special: hot drinks half price after 4pm.',
        'Five tips for keeping bread fresh longer.',
    ];

    public function handle(SocialProviderManager $providers, CurrentWorkspace $current): int
    {
        if (config('social.driver') !== 'fake') {
            $this->components->error('metrics:backfill-fake only runs with SOCIAL_DRIVER=fake: it writes fake published posts.');

            return self::FAILURE;
        }

        if ($this->laravel->environment('production')) {
            $this->components->error('metrics:backfill-fake never runs in production.');

            return self::FAILURE;
        }

        $days = (int) $this->option('days');

        if ($days < 1 || $days > 730) {
            $this->components->error('--days must be between 1 and 730.');

            return self::FAILURE;
        }

        $workspaces = Workspace::query()
            ->when($this->option('workspace'), fn ($q, $id) => $q->whereKey((int) $id))
            ->orderBy('id')
            ->get();

        if ($workspaces->isEmpty()) {
            $this->components->warn('No workspace found.');

            return self::SUCCESS;
        }

        $now = CarbonImmutable::now()->utc();

        foreach ($workspaces as $workspace) {
            $current->runAs($workspace, function () use ($workspace, $days, $now, $providers): void {
                DB::transaction(fn () => $this->backfillWorkspace($workspace, $days, $now, $providers));
            });
        }

        return self::SUCCESS;
    }

    protected function backfillWorkspace(Workspace $workspace, int $days, CarbonImmutable $now, SocialProviderManager $providers): void
    {
        $existing = PostTarget::query()->where('settings->'.self::MARKER, true)->pluck('post_id')->unique();

        if ($existing->isNotEmpty()) {
            if (! $this->option('fresh')) {
                $this->components->info("Workspace #{$workspace->id} already has backfilled data (use --fresh to replace it).");

                return;
            }

            Post::query()->whereKey($existing->all())->get()->each->delete();
        }

        $channels = Channel::query()->where('status', ChannelStatus::Active)->orderBy('id')->get();
        $posts = 0;

        foreach ($channels as $channel) {
            $provider = $providers->for($channel->provider);

            if (! $provider instanceof FakeProvider) {
                continue;
            }

            $this->backfillChannelMetrics($channel, $provider, $days, $now);
            $posts += $this->backfillPosts($workspace, $channel, $provider, $days, $now);
        }

        $this->components->info("Workspace #{$workspace->id}: {$channels->count()} channel(s), {$posts} post(s), {$days} day(s).");
    }

    protected function backfillChannelMetrics(Channel $channel, FakeProvider $provider, int $days, CarbonImmutable $now): void
    {
        $rows = [];

        for ($d = $days; $d >= 0; $d--) {
            $day = $now->subDays($d)->startOfDay();
            $metrics = $provider->channelMetricsOn($channel, $day);

            $rows[] = [
                'workspace_id' => $channel->workspace_id,
                'channel_id' => $channel->id,
                'date' => $day->toDateString(),
                'followers' => $metrics->followers,
                'impressions' => $metrics->impressions,
                'created_at' => $now,
                'updated_at' => $now,
            ];
        }

        ChannelMetric::query()->upsert($rows, ['channel_id', 'date'], ['followers', 'impressions', 'updated_at']);
    }

    protected function backfillPosts(Workspace $workspace, Channel $channel, FakeProvider $provider, int $days, CarbonImmutable $now): int
    {
        $created = 0;
        $offset = $channel->id % self::POST_EVERY_DAYS;

        for ($d = $days - $offset; $d >= 0; $d -= self::POST_EVERY_DAYS) {
            // Between 08:00 and 20:59 UTC.
            $hour = 8 + (int) floor(FakeProvider::noise("backfill-hour:{$channel->id}:{$d}") * 13);
            $minute = (int) floor(FakeProvider::noise("backfill-minute:{$channel->id}:{$d}") * 60);
            $publishedAt = $now->subDays($d)->setTime($hour, $minute);

            if ($publishedAt->gt($now)) {
                continue;
            }

            $content = self::CONTENT[(int) floor(FakeProvider::noise("backfill-content:{$channel->id}:{$d}") * count(self::CONTENT))];

            $post = Post::query()->create([
                'author_id' => $workspace->owner_id,
                'content' => $content,
                'status' => PostStatus::Published,
                'scheduled_at' => $publishedAt,
            ]);

            $target = PostTarget::query()->create([
                'post_id' => $post->id,
                'channel_id' => $channel->id,
                'settings' => [self::MARKER => true],
                'status' => PostTargetStatus::Published,
            ]);

            $externalId = 'fake_'.$channel->provider->value.'_backfill_'.$target->id;
            $target->forceFill([
                'external_post_id' => $externalId,
                'url' => rtrim((string) config('social.fake.base_url'), '/').'/'.$channel->provider->value.'/posts/'.$externalId,
                'published_at' => $publishedAt,
                'attempts' => 1,
            ])->save();

            $snapshots = [];

            foreach (MetricCheckpoint::cases() as $checkpoint) {
                $bucketAt = $checkpoint->dueAt($publishedAt);

                if ($bucketAt->gt($now)) {
                    continue;
                }

                $metrics = $provider->postMetricsAt($target, $bucketAt);
                $snapshots[] = [
                    'workspace_id' => $target->workspace_id,
                    'post_target_id' => $target->id,
                    'channel_id' => $channel->id,
                    'checkpoint' => $checkpoint->value,
                    ...array_intersect_key($metrics->toArray(), array_flip(PostMetric::COUNTERS)),
                    'captured_at' => $bucketAt,
                    'bucket_at' => $bucketAt,
                    'created_at' => $now,
                    'updated_at' => $now,
                ];
            }

            if ($snapshots !== []) {
                PostMetric::query()->insertOrIgnore($snapshots);
            }

            $created++;
        }

        return $created;
    }
}
