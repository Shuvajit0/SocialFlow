<?php

namespace App\Services\Posts;

use App\Enums\MediaStatus;
use App\Enums\MediaType;
use App\Models\Channel;
use App\Models\Media;
use App\Models\Workspace;
use App\Services\Plans\PlanLimits;
use App\Services\Social\Data\ProviderLimits;
use App\Services\Social\SocialProviderManager;
use App\Services\Social\Text\XTextLength;
use Illuminate\Support\Collection;

/**
 * Pre-publish validation (docs/PLAN.md): every rule comes from the channel
 * provider's limits(). Runs when a post is scheduled / published now, so the
 * user sees the error while saving, never later in the publish job.
 * resources/js/lib/post-validation.ts mirrors these rules for live warnings.
 */
class PostValidator
{
    public function __construct(protected SocialProviderManager $providers, protected PlanLimits $plans) {}

    public function limitsFor(Channel $channel): ProviderLimits
    {
        return $this->providers->for($channel->provider)->limits();
    }

    public static function length(string $text, ProviderLimits $limits): int
    {
        return $limits->lengthCounter === ProviderLimits::LENGTH_X_WEIGHTED
            ? XTextLength::weightedLength($text)
            : mb_strlen($text);
    }

    /**
     * @param  Collection<int, Channel>  $channels
     * @param  array<int|string, string|null>  $overrides  channel id => override text
     * @param  Collection<int, Media>  $media  in order
     * @return array<string, array<int, string>> error key => messages
     */
    public function validate(string $content, Collection $channels, array $overrides, Collection $media): array
    {
        $errors = [];

        foreach ($media as $item) {
            if ($item->trashed()) {
                $errors['media_ids'][] = "{$item->original_name} was removed; remove it from the post.";
            } elseif ($item->status === MediaStatus::Failed) {
                $errors['media_ids'][] = "{$item->original_name} could not be processed; remove it from the post.";
            }
        }

        $images = $media->filter(fn (Media $m) => $m->type === MediaType::Image);
        $videos = $media->filter(fn (Media $m) => $m->type === MediaType::Video);

        $locked = $this->lockedIds($channels);

        foreach ($channels as $channel) {
            $limits = $this->limitsFor($channel);
            $platform = $channel->provider->name;
            $key = "targets.{$channel->id}";
            $text = self::effectiveContent($content, $overrides[$channel->id] ?? null);

            if (! $channel->isActive()) {
                $errors['channel_ids'][] = "{$channel->name} needs to be reconnected before posting.";
            }

            if (in_array((int) $channel->id, $locked, true)) {
                $errors['channel_ids'][] = $this->plans->channelLockedMessage($channel);
            }

            $length = self::length($text, $limits);

            if ($length > $limits->maxCharacters) {
                $errors["{$key}.content"][] = "{$platform} allows {$limits->maxCharacters} characters; this post has {$length}.";
            }

            if (trim($text) === '' && $media->isEmpty()) {
                $errors["{$key}.content"][] = "Write something or attach media for {$platform}.";
            }

            if ($limits->requiresMedia && $media->isEmpty()) {
                $errors["{$key}.media"][] = "{$platform} needs at least one image or video.";
            }

            if ($media->count() > $limits->maxMedia) {
                $errors["{$key}.media"][] = "{$platform} allows at most {$limits->maxMedia} media items.";
            }

            if (! $limits->allowsMixedMedia && $images->isNotEmpty() && $videos->isNotEmpty()) {
                $errors["{$key}.media"][] = "{$platform} does not allow images and videos in one post.";
            }

            if ($videos->count() > $limits->maxVideos) {
                $errors["{$key}.media"][] = "{$platform} allows at most {$limits->maxVideos} video(s) per post.";
            }

            foreach ($videos as $video) {
                if ($limits->maxVideoDurationSeconds !== null && $video->duration !== null && $video->duration > $limits->maxVideoDurationSeconds) {
                    $errors["{$key}.media"][] = sprintf(
                        '%s: %s is %ds long; %s allows %ds.',
                        $platform, $video->original_name, (int) ceil($video->duration), $platform, $limits->maxVideoDurationSeconds,
                    );
                }

                if ($limits->maxVideoSizeBytes !== null && $video->size > $limits->maxVideoSizeBytes) {
                    $errors["{$key}.media"][] = sprintf(
                        '%s: %s is %s; %s allows %s.',
                        $platform, $video->original_name, self::megabytes($video->size), $platform, self::megabytes($limits->maxVideoSizeBytes),
                    );
                }
            }
        }

        return array_map(fn (array $messages) => array_values(array_unique($messages)), $errors);
    }

    /**
     * Channels locked by their workspace's plan (PlanLimits).
     *
     * @param  Collection<int, Channel>  $channels
     * @return array<int, int>
     */
    protected function lockedIds(Collection $channels): array
    {
        $ids = [];

        foreach ($channels->pluck('workspace_id')->unique() as $workspaceId) {
            $workspace = Workspace::find($workspaceId);

            if ($workspace !== null) {
                $ids = [...$ids, ...$this->plans->lockedChannelIds($workspace)];
            }
        }

        return $ids;
    }

    public static function effectiveContent(string $content, ?string $override): string
    {
        return $override !== null && trim($override) !== '' ? $override : $content;
    }

    protected static function megabytes(int $bytes): string
    {
        return number_format($bytes / 1024 / 1024, $bytes >= 10 * 1024 * 1024 ? 0 : 1).' MB';
    }
}
