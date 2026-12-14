<?php

namespace App\Console\Commands;

use App\Enums\PostStatus;
use App\Models\Post;
use App\Services\Posts\PostDispatcher;
use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;

#[Signature('posts:dispatch-due')]
#[Description('Queue a publish job for every target of posts that are due')]
class DispatchDuePosts extends Command
{
    public function handle(PostDispatcher $dispatcher): int
    {
        $ids = Post::acrossWorkspaces()
            ->where('status', PostStatus::Scheduled)
            ->where('scheduled_at', '<=', now())
            ->orderBy('scheduled_at')
            ->pluck('id');

        $dispatched = 0;

        foreach ($ids as $id) {
            $dispatched += $dispatcher->dispatch($id);
        }

        $this->components->info("Dispatched {$dispatched} publish job(s).");

        return self::SUCCESS;
    }
}
