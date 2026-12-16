<?php

namespace App\Services\Posts;

use App\Enums\PostTargetStatus;
use App\Models\Channel;
use App\Models\Post;
use App\Models\PostTarget;
use Illuminate\Support\Collection;

/**
 * One pending target per channel, with optional override text. Used by the
 * composer (on every save) and by the agent's drafts.
 */
final class PostTargets
{
    /**
     * @param  Collection<int, Channel>  $channels
     * @param  array<int, string|null>  $overrides
     */
    public static function rebuild(Post $post, Collection $channels, array $overrides): void
    {
        $post->targets()->delete();

        foreach ($channels as $channel) {
            PostTarget::create([
                'post_id' => $post->id,
                'channel_id' => $channel->id,
                'override_content' => $overrides[$channel->id] ?? null,
                'status' => PostTargetStatus::Pending,
            ]);
        }
    }
}
