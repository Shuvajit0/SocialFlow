<?php

namespace App\Console\Commands;

use App\Enums\PostStatus;
use App\Events\MediaExpiringSoon;
use App\Models\Media;
use App\Models\Workspace;
use App\Services\Media\MediaRetention;
use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\DB;

/**
 * Daily unused-media cleanup (docs/PLAN.md, "Unused media cleanup").
 *
 * 1. Sweep: media kept forever (expires_at null) that no scheduled, publishing
 *    or published post uses any more gets an expiry again (safety net for
 *    changes that fired no model events).
 * 2. Warn: media expiring within `warn_before_days` -> MediaExpiringSoon, once.
 *    Deletion never happens sooner than `warn_before_days` after the warning.
 * 3. Delete: expired and warned media. The media_post references are checked
 *    again under a row lock right before deleting; media still used by a
 *    scheduled / publishing / published post is never deleted. Draft
 *    references are kept (pointing at the trashed row) for the composer's
 *    "media removed" note.
 */
#[Signature('media:cleanup-expired')]
#[Description('Warn about and delete unused media whose retention has expired')]
class CleanupExpiredMedia extends Command
{
    public function handle(MediaRetention $retention): int
    {
        $swept = $this->sweep($retention);
        $warned = $this->warnExpiringSoon();
        [$deleted, $kept] = $this->deleteExpired($retention);

        $this->info("Swept {$swept}, warned {$warned}, deleted {$deleted}, kept {$kept} (still in use).");

        return self::SUCCESS;
    }

    protected function sweep(MediaRetention $retention): int
    {
        $count = 0;

        Media::acrossWorkspaces()
            ->whereNull('expires_at')
            ->whereNotExists(fn ($q) => $q->select(DB::raw(1))
                ->from('media_post')
                ->join('posts', 'posts.id', '=', 'media_post.post_id')
                ->whereColumn('media_post.media_id', 'media.id')
                ->whereIn('posts.status', array_map(fn (PostStatus $s) => $s->value, PostStatus::keepingMediaForever())))
            ->chunkById(200, function ($chunk) use ($retention, &$count): void {
                foreach ($chunk as $media) {
                    $retention->recalculate($media);
                    $count += $media->expires_at !== null ? 1 : 0;
                }
            });

        return $count;
    }

    protected function warnExpiringSoon(): int
    {
        $warnDays = (int) config('media.warn_before_days', 2);
        $earliestDeletion = now()->addDays($warnDays);
        $count = 0;

        Media::acrossWorkspaces()
            ->whereNotNull('expires_at')
            ->whereNull('expiry_notified_at')
            ->where('expires_at', '<=', $earliestDeletion)
            ->orderBy('workspace_id')
            ->get()
            ->groupBy('workspace_id')
            ->each(function ($media, $workspaceId) use ($earliestDeletion, &$count): void {
                foreach ($media as $item) {
                    $item->forceFill([
                        'expiry_notified_at' => now(),
                        // Always give the user the full warning period.
                        'expires_at' => $item->expires_at->lessThan($earliestDeletion) ? $earliestDeletion : $item->expires_at,
                    ])->save();
                }

                $workspace = Workspace::find($workspaceId);

                if ($workspace !== null) {
                    MediaExpiringSoon::dispatch($workspace, $media->values());
                }

                $count += $media->count();
            });

        return $count;
    }

    /**
     * @return array{0: int, 1: int}
     */
    protected function deleteExpired(MediaRetention $retention): array
    {
        $deleted = 0;
        $kept = 0;

        $ids = $this->expiredQuery(Media::acrossWorkspaces())->pluck('id');

        foreach ($ids as $id) {
            DB::transaction(function () use ($id, $retention, &$deleted, &$kept): void {
                /** @var Media|null $media */
                $media = $this->expiredQuery(Media::acrossWorkspaces()->whereKey($id))
                    ->lockForUpdate()
                    ->first();

                if ($media === null) {
                    return; // Changed since we listed it.
                }

                // Re-check references right before deleting.
                if ($retention->isHeld($media)) {
                    $retention->recalculate($media);
                    $kept++;

                    return;
                }

                // Only drafts (or nothing) use it: its retention really expired.
                // The media_post rows stay (media is only soft deleted) so the
                // composer can show "media removed" on those drafts; trashed
                // media never counts as a reference and is never published.
                $media->deleteFiles();
                $media->delete();
                $deleted++;
            });
        }

        return [$deleted, $kept];
    }

    /**
     * @param  Builder<Media>  $query
     * @return Builder<Media>
     */
    protected function expiredQuery(Builder $query): Builder
    {
        return $query
            ->whereNotNull('expires_at')
            ->where('expires_at', '<=', now())
            ->whereNotNull('expiry_notified_at');
    }
}
