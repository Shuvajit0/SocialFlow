<?php

namespace App\Jobs;

use App\Enums\WorkspaceRole;
use App\Models\Post;
use App\Models\PostComment;
use App\Models\User;
use App\Models\Workspace;
use App\Notifications\PostCommentsDigestNotification;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Support\Facades\Cache;

/**
 * Sends one email with every comment on a post that a user hasn't been
 * mailed about yet. Dispatched (delayed by the comment window) by the first
 * comment in a window; later comments in the window only land in the digest.
 */
class SendCommentDigest implements ShouldQueue
{
    use Dispatchable, Queueable;

    public function __construct(public int $userId, public int $postId, public int $fromCommentId) {}

    public static function windowKey(int $userId, int $postId): string
    {
        return "notify:comment-window:{$userId}:{$postId}";
    }

    public static function lastMailedKey(int $userId, int $postId): string
    {
        return "notify:comment-mailed:{$userId}:{$postId}";
    }

    public function handle(): void
    {
        Cache::forget(self::windowKey($this->userId, $this->postId));

        $user = User::find($this->userId);
        $post = Post::acrossWorkspaces()->find($this->postId);

        if ($user === null || $post === null) {
            return;
        }

        $role = $user->roleIn($post->workspace_id);

        if ($role === null || ! $post->isVisibleTo($role)) {
            return;
        }

        $after = max($this->fromCommentId - 1, (int) Cache::get(self::lastMailedKey($this->userId, $this->postId), 0));

        $comments = PostComment::acrossWorkspaces()
            ->with('user')
            ->where('post_id', $post->id)
            ->where('id', '>', $after)
            ->where(fn ($q) => $q->whereNull('user_id')->orWhere('user_id', '!=', $user->id))
            ->when($role === WorkspaceRole::Client, fn ($q) => $q->where('internal', false))
            ->orderBy('id')
            ->get();

        if ($comments->isEmpty()) {
            return;
        }

        Cache::put(self::lastMailedKey($this->userId, $this->postId), $comments->max('id'), now()->addDays(7));

        $user->notify(new PostCommentsDigestNotification(
            $post->workspace_id,
            Workspace::find($post->workspace_id)?->name ?? '',
            $post->id,
            str((string) preg_replace('/\s+/u', ' ', trim($post->content)))->limit(80)->toString(),
            $comments->map(fn (PostComment $c) => [
                'author' => $c->user?->name ?? 'Someone',
                'body' => str($c->body)->limit(500)->toString(),
            ])->all(),
        ));
    }
}
