<?php

namespace App\Console\Commands;

use App\Enums\PostStatus;
use App\Enums\PostTargetStatus;
use App\Jobs\PublishToChannel;
use App\Models\Post;
use App\Support\CurrentWorkspace;
use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;

#[Signature('posts:dispatch-due')]
#[Description('Queue a publish job for every target of posts that are due')]
class DispatchDuePosts extends Command
{
    public function handle(CurrentWorkspace $current): int
    {
        $ids = Post::acrossWorkspaces()
            ->where('status', PostStatus::Scheduled)
            ->where('scheduled_at', '<=', now())
            ->orderBy('scheduled_at')
            ->pluck('id');

        $dispatched = 0;

        foreach ($ids as $id) {
            $dispatched += DB::transaction(function () use ($id, $current): int {
                /** @var Post|null $post */
                $post = Post::acrossWorkspaces()->lockForUpdate()->find($id);

                // Re-check under the lock: another run may have taken it.
                if ($post === null || $post->status !== PostStatus::Scheduled || $post->scheduled_at->isFuture()) {
                    return 0;
                }

                return $current->runAs($post->workspace_id, function () use ($post): int {
                    $targets = $post->targets()
                        ->with('channel')
                        ->where('status', PostTargetStatus::Pending)
                        ->get();

                    $post->status = $targets->isEmpty() ? PostStatus::Failed : PostStatus::Publishing;
                    $post->save();

                    foreach ($targets as $target) {
                        $target->status = PostTargetStatus::Queued;
                        $target->save();

                        PublishToChannel::dispatch($target->id)
                            ->onQueue($target->channel->provider->publishQueue())
                            ->afterCommit();
                    }

                    return $targets->count();
                });
            });
        }

        $this->components->info("Dispatched {$dispatched} publish job(s).");

        return self::SUCCESS;
    }
}
