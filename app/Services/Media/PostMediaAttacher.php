<?php

namespace App\Services\Media;

use App\Models\Media;
use App\Models\Post;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * The one way to attach media to a post or detach it: checks the workspace
 * and keeps `expires_at` / `last_attached_at` right.
 */
class PostMediaAttacher
{
    public function __construct(protected MediaRetention $retention) {}

    /**
     * @param  array<int, int|string>  $mediaIds
     *
     * @throws ValidationException when a media id is unknown or belongs to another workspace
     */
    public function attach(Post $post, array $mediaIds): void
    {
        $ids = array_values(array_unique(array_map('intval', $mediaIds)));

        DB::transaction(function () use ($post, $ids): void {
            // Locked so a concurrent CleanupExpiredMedia sees the new reference.
            $media = Media::acrossWorkspaces()
                ->whereKey($ids)
                ->where('workspace_id', $post->workspace_id)
                ->lockForUpdate()
                ->get();

            if ($media->count() !== count($ids)) {
                throw ValidationException::withMessages([
                    'media_ids' => 'Some media could not be found in this workspace.',
                ]);
            }

            $order = (int) DB::table('media_post')->where('post_id', $post->getKey())->max('order');

            foreach ($ids as $id) {
                $post->media()->syncWithoutDetaching([$id => ['order' => ++$order]]);
            }

            foreach ($media as $item) {
                $item->last_attached_at = now();
                $item->save();
                $this->retention->recalculate($item);
            }
        });
    }

    /**
     * Make the post's media exactly $mediaIds, in that order. References to
     * media that was removed (trashed) and is not in the list are dropped.
     *
     * @param  array<int, int|string>  $mediaIds
     *
     * @throws ValidationException when a media id is unknown, trashed or belongs to another workspace
     */
    public function sync(Post $post, array $mediaIds): void
    {
        $ids = array_values(array_unique(array_map('intval', $mediaIds)));

        DB::transaction(function () use ($post, $ids): void {
            $media = Media::acrossWorkspaces()
                ->whereKey($ids)
                ->where('workspace_id', $post->workspace_id)
                ->lockForUpdate()
                ->get()
                ->keyBy('id');

            if ($media->count() !== count($ids)) {
                throw ValidationException::withMessages([
                    'media_ids' => 'Some media could not be found in this workspace.',
                ]);
            }

            $previous = DB::table('media_post')->where('post_id', $post->getKey())->pluck('media_id')->map(fn ($id) => (int) $id)->all();

            $sync = [];
            foreach ($ids as $position => $id) {
                $sync[$id] = ['order' => $position + 1];
            }
            $post->media()->sync($sync);

            foreach ($ids as $id) {
                if (! in_array($id, $previous, true)) {
                    $media[$id]->last_attached_at = now();
                    $media[$id]->save();
                }
            }

            $this->retention->recalculateMany(array_unique([...$previous, ...$ids]));
        });
    }

    public function detach(Post $post, Media $media): void
    {
        DB::transaction(function () use ($post, $media): void {
            $post->media()->detach($media->getKey());
            $this->retention->recalculate($media);
        });
    }
}
