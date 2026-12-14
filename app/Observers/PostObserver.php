<?php

namespace App\Observers;

use App\Enums\PostStatus;
use App\Models\Post;
use App\Services\Media\MediaRetention;
use Illuminate\Support\Facades\DB;

/**
 * Keeps media expiry in step with the posts that use it
 * (docs/PLAN.md, "Unused media cleanup").
 */
class PostObserver
{
    /** @var array<int, array<int, int>> media ids of posts being deleted, by post id */
    protected static array $deletingMedia = [];

    public function __construct(protected MediaRetention $retention) {}

    public function updated(Post $post): void
    {
        // Status change (scheduled -> draft, published, ...) or a draft edit.
        if ($post->wasChanged('status') || $post->status === PostStatus::Draft) {
            $this->retention->recalculateMany($this->mediaIds($post));
        }
    }

    public function deleting(Post $post): void
    {
        // The FK cascade on media_post fires no model events: detach here and
        // recalculate once the post is gone.
        static::$deletingMedia[$post->getKey()] = $this->mediaIds($post);
        DB::table('media_post')->where('post_id', $post->getKey())->delete();
    }

    public function deleted(Post $post): void
    {
        $ids = static::$deletingMedia[$post->getKey()] ?? [];
        unset(static::$deletingMedia[$post->getKey()]);

        $this->retention->recalculateMany($ids);
    }

    /**
     * @return array<int, int>
     */
    protected function mediaIds(Post $post): array
    {
        return DB::table('media_post')
            ->where('post_id', $post->getKey())
            ->pluck('media_id')
            ->map(fn ($id) => (int) $id)
            ->all();
    }
}
