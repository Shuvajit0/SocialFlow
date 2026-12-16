<?php

namespace App\Console\Commands;

use App\Enums\ChannelStatus;
use App\Enums\MediaStatus;
use App\Enums\MediaType;
use App\Enums\MetricCheckpoint;
use App\Enums\PostStatus;
use App\Enums\PostTargetStatus;
use App\Models\Channel;
use App\Models\ChannelMetric;
use App\Models\Media;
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
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;

/**
 * Fills dev / e2e databases with analytics history, so the dashboard has
 * something to show: daily channel metrics and three published posts a day
 * per channel (now and then a fourth at an off-peak hour), each with its due 1h / 24h / 7d snapshots. All numbers come
 * from FakeProvider (deterministic per channel / target).
 *
 * Posts go out at typical local hours (social.fake.audience_timezone) and
 * are a mix of text, one image, several images and video (placeholder
 * files from database/fixtures/backfill), so the best-time heatmap and the
 * content type comparison show FakeProvider's pattern.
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

    /** `original_name` prefix of the placeholder media this command made. */
    public const MEDIA_PREFIX = 'backfill-';

    /**
     * One post a day per group: the local hour is one of the group's hours.
     * Covers night (06:00), lunch and evening, so cells are comparable.
     */
    protected const HOURS = [
        [6, 9, 11],
        [12, 13, 16],
        [19, 20, 21, 23],
    ];

    /**
     * Now and then (OCCASIONAL_CHANCE a day) an extra post at an off-peak
     * hour, so some heatmap cells have only a post or two ("not enough data").
     */
    protected const OCCASIONAL_HOURS = [7, 10, 14, 17, 22];

    protected const OCCASIONAL_CHANCE = 0.25;

    /** Cumulative share of each content type: 40% text, 25% image, 15% images, 20% video. */
    protected const CONTENT_MIX = [
        ['text', 0.40],
        ['image', 0.65],
        ['images', 0.80],
        ['video', 1.00],
    ];

    /** Placeholder files: [fixture, thumbnail fixture, type, mime]. */
    protected const MEDIA_FIXTURES = [
        ['image-1.jpg', 'image-1-thumb.webp', MediaType::Image, 'image/jpeg'],
        ['image-2.jpg', 'image-2-thumb.webp', MediaType::Image, 'image/jpeg'],
        ['image-3.jpg', 'image-3-thumb.webp', MediaType::Image, 'image/jpeg'],
        ['image-4.jpg', 'image-4-thumb.webp', MediaType::Image, 'image/jpeg'],
        ['video.mp4', 'video-thumb.webp', MediaType::Video, 'video/mp4'],
        ['video.mp4', 'video-thumb.webp', MediaType::Video, 'video/mp4'],
    ];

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
            $this->backfillMedia()->each(function (Media $media): void {
                $media->deleteFiles();
                $media->forceDelete();
            });
        }

        $channels = Channel::query()->where('status', ChannelStatus::Active)->orderBy('id')->get();
        $posts = 0;
        $media = $channels->isEmpty() ? collect() : $this->createMedia($workspace);

        foreach ($channels as $channel) {
            $provider = $providers->for($channel->provider);

            if (! $provider instanceof FakeProvider) {
                continue;
            }

            $this->backfillChannelMetrics($channel, $provider, $days, $now);
            $posts += $this->backfillPosts($workspace, $channel, $provider, $days, $now, $media);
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

    /**
     * @return Collection<int, Media>
     */
    protected function backfillMedia(): Collection
    {
        return Media::withTrashed()->where('original_name', 'like', self::MEDIA_PREFIX.'%')->get();
    }

    /**
     * Copies the placeholder fixtures to the media disk as ready, kept
     * (expires_at null) media rows, shared by the backfilled posts.
     *
     * @return Collection<string, Collection<int, Media>> keyed by MediaType value
     */
    protected function createMedia(Workspace $workspace): Collection
    {
        $disk = (string) config('media.disk');
        $fixtures = database_path('fixtures/backfill');
        $created = collect();

        foreach (self::MEDIA_FIXTURES as $i => [$file, $thumb, $type, $mime]) {
            $base = "workspaces/{$workspace->id}/media/".Str::uuid();
            $path = $base.'.'.pathinfo($file, PATHINFO_EXTENSION);
            $thumbPath = $base.'-thumb.webp';

            Storage::disk($disk)->put($path, (string) file_get_contents("{$fixtures}/{$file}"));
            Storage::disk($disk)->put($thumbPath, (string) file_get_contents("{$fixtures}/{$thumb}"));

            $created->push(Media::query()->create([
                'uploaded_by' => $workspace->owner_id,
                'disk' => $disk,
                'path' => $path,
                'original_name' => self::MEDIA_PREFIX.($i + 1).'-'.$file,
                'mime' => $mime,
                'type' => $type,
                'size' => (int) filesize("{$fixtures}/{$file}"),
                'width' => 640,
                'height' => 640,
                'duration' => $type === MediaType::Video ? 1.0 : null,
                'variants' => [
                    $type === MediaType::Image ? 'thumb' : 'thumbnail' => [
                        'path' => $thumbPath, 'width' => 320, 'height' => 320,
                        'size' => (int) filesize("{$fixtures}/{$thumb}"), 'mime' => 'image/webp',
                    ],
                ],
                'status' => MediaStatus::Ready,
                'expires_at' => null,
            ]));
        }

        return $created->groupBy(fn (Media $m) => $m->type->value);
    }

    /**
     * Media ids (in order) for a post of the given content kind.
     *
     * @param  Collection<string, Collection<int, Media>>  $media
     * @return array<int, int>
     */
    protected function mediaFor(string $kind, Collection $media, string $key): array
    {
        $images = $media->get(MediaType::Image->value, collect())->values();
        $videos = $media->get(MediaType::Video->value, collect())->values();
        $pick = fn (Collection $items, string $salt) => $items->isEmpty() ? null
            : $items[(int) floor(FakeProvider::noise("{$key}:{$salt}") * $items->count())];

        $ids = match ($kind) {
            'image' => [$pick($images, 'image')?->id],
            'images' => $images->sortBy(fn (Media $m) => FakeProvider::noise("{$key}:order:{$m->id}"))
                ->take(2 + (int) floor(FakeProvider::noise("{$key}:count") * 2))->pluck('id')->all(),
            'video' => [$pick($videos, 'video')?->id],
            default => [],
        };

        return array_values(array_filter($ids));
    }

    protected function contentKind(string $key): string
    {
        $roll = FakeProvider::noise("{$key}:type");

        foreach (self::CONTENT_MIX as [$kind, $upTo]) {
            if ($roll < $upTo) {
                return $kind;
            }
        }

        return 'text';
    }

    /**
     * @param  Collection<string, Collection<int, Media>>  $media
     */
    protected function backfillPosts(Workspace $workspace, Channel $channel, FakeProvider $provider, int $days, CarbonImmutable $now, Collection $media): int
    {
        $created = 0;
        $timezone = (string) config('social.fake.audience_timezone', 'UTC');
        $today = $now->setTimezone($timezone)->startOfDay();

        for ($d = $days; $d >= 0; $d--) {
            $groups = self::HOURS;

            if (FakeProvider::noise("backfill:{$channel->id}:{$d}:occasional") < self::OCCASIONAL_CHANCE) {
                $groups[] = self::OCCASIONAL_HOURS;
            }

            foreach ($groups as $group => $hours) {
                $key = "backfill:{$channel->id}:{$d}:{$group}";
                $hour = $hours[(int) floor(FakeProvider::noise("{$key}:hour") * count($hours))];
                $minute = (int) floor(FakeProvider::noise("{$key}:minute") * 60);
                $publishedAt = $today->subDays($d)->setTime($hour, $minute)->utc();

                if ($publishedAt->gt($now)) {
                    continue;
                }

                $this->backfillPost($workspace, $channel, $provider, $now, $publishedAt, $key, $this->mediaFor($this->contentKind($key), $media, $key));
                $created++;
            }
        }

        return $created;
    }

    /**
     * @param  array<int, int>  $mediaIds
     */
    protected function backfillPost(Workspace $workspace, Channel $channel, FakeProvider $provider, CarbonImmutable $now, CarbonImmutable $publishedAt, string $key, array $mediaIds): void
    {
        $content = self::CONTENT[(int) floor(FakeProvider::noise("{$key}:content") * count(self::CONTENT))];

        $post = Post::query()->create([
            'author_id' => $workspace->owner_id,
            'content' => $content,
            'status' => PostStatus::Published,
            'scheduled_at' => $publishedAt,
        ]);

        $post->media()->attach(collect($mediaIds)->mapWithKeys(fn (int $id, int $order) => [$id => ['order' => $order]])->all());
        $post->load('media:media.id,media.type');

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
        // FakeProvider reads the content type from the post's media.
        $target->setRelation('post', $post);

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
    }
}
