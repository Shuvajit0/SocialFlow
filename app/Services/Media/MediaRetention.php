<?php

namespace App\Services\Media;

use App\Enums\PostStatus;
use App\Models\Media;
use App\Models\Workspace;
use App\Support\CurrentWorkspace;
use Illuminate\Support\Facades\DB;

/**
 * Decides `expires_at` for media (docs/PLAN.md, "Unused media cleanup").
 *
 * recalculate() is a pure function of the media's current post references:
 * - on a published / partially published post -> null, for good (those
 *   statuses are final);
 * - else on a scheduled / publishing post -> null while that lasts;
 * - else (only drafts or other pre-schedule posts, or no post at all) ->
 *   now + the plan's retention days, so editing a draft extends it.
 */
class MediaRetention
{
    public function daysFor(Workspace|int $workspace): int
    {
        $plan = $workspace instanceof Workspace
            ? $workspace->plan
            : Workspace::query()->whereKey($workspace)->value('plan');

        $days = config('media.retention_days')[$plan] ?? config('media.default_retention_days', 30);

        return (int) $days;
    }

    public function onUpload(Media $media): void
    {
        // A new row has no workspace_id until it is created: use the current one.
        $workspaceId = $media->workspace_id ?? app(CurrentWorkspace::class)->id();

        $media->expires_at = now()->addDays($this->daysFor((int) $workspaceId));
        $media->expiry_notified_at = null;
    }

    /**
     * Statuses of every post that references this media (across workspaces:
     * used by jobs and console commands too).
     *
     * @return array<int, PostStatus>
     */
    public function referencingStatuses(Media|int $media): array
    {
        // A trashed media's pivot rows only remain so the composer can show
        // "media removed"; they are never an active reference.
        return DB::table('media_post')
            ->join('posts', 'posts.id', '=', 'media_post.post_id')
            ->join('media', 'media.id', '=', 'media_post.media_id')
            ->whereNull('media.deleted_at')
            ->where('media_post.media_id', $media instanceof Media ? $media->getKey() : $media)
            ->pluck('posts.status')
            ->map(fn (string $status) => PostStatus::from($status))
            ->all();
    }

    /**
     * True if a post that must keep its media (scheduled, publishing,
     * published) references it.
     */
    public function isHeld(Media|int $media): bool
    {
        $holding = [...PostStatus::keepingMediaForever(), ...PostStatus::holdingMedia()];

        return collect($this->referencingStatuses($media))
            ->contains(fn (PostStatus $s) => in_array($s, $holding, true));
    }

    public function recalculate(Media $media): void
    {
        if ($media->trashed()) {
            return;
        }

        if ($this->isHeld($media)) {
            $media->expires_at = null;
            $media->expiry_notified_at = null;
        } else {
            $media->expires_at = now()->addDays($this->daysFor($media->workspace_id));
            $media->expiry_notified_at = null;
        }

        if ($media->isDirty(['expires_at', 'expiry_notified_at'])) {
            $media->save();
        }
    }

    /**
     * @param  iterable<int, int>  $mediaIds
     */
    public function recalculateMany(iterable $mediaIds): void
    {
        foreach ($mediaIds as $id) {
            $media = Media::acrossWorkspaces()->find($id);

            if ($media !== null) {
                $this->recalculate($media);
            }
        }
    }
}
