<?php

namespace App\Http\Presenters;

use App\Enums\MediaType;
use App\Enums\PostSource;
use App\Enums\PostStatus;
use App\Enums\WorkspaceRole;
use App\Models\Approval;
use App\Models\Channel;
use App\Models\Media;
use App\Models\Post;
use App\Models\PostComment;
use App\Models\PostTarget;
use App\Models\User;
use App\Models\Workspace;
use App\Services\Posts\PostValidator;
use Illuminate\Support\Facades\Gate;

/**
 * Page payloads shared by the composer, the post page and the Needs approval page.
 */
class PostPresenter
{
    public function __construct(protected PostValidator $validator) {}

    /**
     * Everything a reviewer sees: the preview per channel, schedule, author,
     * the version token for approve / reject, and whether this user may decide.
     *
     * Expects targets.channel, media (withTrashed) and author loaded.
     *
     * @return array<string, mixed>
     */
    public function review(Post $post, User $user, Workspace $workspace): array
    {
        $decision = $post->status === PostStatus::PendingApproval
            ? Gate::forUser($user)->inspect('decidePost', [$workspace, $post])
            : null;

        return [
            'id' => $post->id,
            'content' => $post->content,
            'status' => $post->status->value,
            'version' => $post->version(),
            'scheduled_at' => $post->scheduled_at?->toIso8601String(),
            'scheduled_local' => $post->scheduledAtLocal()?->format('M j, Y g:i A'),
            'scheduled_input' => $post->scheduledAtLocal()?->format('Y-m-d\TH:i'),
            'is_past' => $post->scheduled_at !== null && ! $post->scheduled_at->isFuture(),
            'timezone' => $post->timezone,
            'author' => $post->author?->name,
            'by_agent' => $post->source === PostSource::Agent,
            'agent_run_id' => $post->agent_run_id,
            'targets' => $post->targets->map(fn (PostTarget $t) => [
                'channel' => $this->channel($t->channel),
                'text' => $t->override_content ?? $post->content,
                'status' => $t->status->value,
                'url' => $t->url,
            ])->values(),
            'media' => $post->media->map(fn (Media $m) => $this->media($m))->values(),
            'can_decide' => $decision?->allowed() ?? false,
            'decide_blocked_reason' => $decision !== null && $decision->denied() && Gate::forUser($user)->allows('approvePosts', $workspace)
                ? $decision->message()
                : null,
        ];
    }

    /**
     * Comments and approval history in one timeline, oldest first. Clients
     * never get internal comments; the approval history is visible to all.
     *
     * @return array<int, array<string, mixed>>
     */
    public function thread(Post $post, ?WorkspaceRole $role): array
    {
        $comments = $post->comments()
            ->with('user:id,name')
            ->when($role === WorkspaceRole::Client, fn ($q) => $q->where('internal', false))
            ->get()
            ->map(fn (PostComment $c) => [
                'key' => 'c'.$c->id,
                'type' => 'comment',
                'user' => $c->user?->name ?? 'Deleted user',
                'body' => $c->body,
                'internal' => $c->internal,
                'action' => null,
                'at' => $c->created_at?->toIso8601String(),
                'sort' => $c->created_at?->getTimestamp() ?? 0,
                'rank' => 1,
                'id' => $c->id,
            ]);

        $history = $post->approvals()
            ->with('user:id,name')
            ->get()
            ->map(fn (Approval $a) => [
                'key' => 'a'.$a->id,
                'type' => 'approval',
                'user' => $a->user?->name ?? 'Deleted user',
                'body' => $a->comment,
                'internal' => false,
                'action' => $a->action->value,
                'at' => $a->created_at?->toIso8601String(),
                'sort' => $a->created_at?->getTimestamp() ?? 0,
                'rank' => 0,
                'id' => $a->id,
            ]);

        return $comments->concat($history)
            // Same second: approvals before comments, then by numeric id (a
            // string key would put 'a10' before 'a9').
            ->sortBy([['sort', 'asc'], ['rank', 'asc'], ['id', 'asc']])
            ->map(fn (array $e) => collect($e)->except(['sort', 'rank', 'id'])->all())
            ->values()
            ->all();
    }

    /**
     * @return array<string, mixed>
     */
    public function channel(Channel $c): array
    {
        return [
            'id' => $c->id,
            'provider' => $c->provider->value,
            'platform' => $c->provider->name,
            'name' => $c->name,
            'avatar_url' => $c->avatarUrl(),
            'status' => $c->status->value,
            'limits' => $this->validator->limitsFor($c)->toArray(),
        ];
    }

    /**
     * @return array<string, mixed>
     */
    public function media(Media $m): array
    {
        $removed = $m->trashed();

        return [
            'id' => $m->id,
            'name' => $m->original_name,
            'type' => $m->type->value,
            'size' => $m->size,
            'width' => $m->width,
            'height' => $m->height,
            'duration' => $m->duration,
            'status' => $m->status->value,
            'url' => $removed ? null : $m->url(),
            'thumb_url' => $removed ? null : $this->thumbUrl($m),
            'expires_at' => $m->expires_at?->toIso8601String(),
            'removed' => $removed,
        ];
    }

    public function thumbUrl(Media $m): ?string
    {
        return $m->url($m->type === MediaType::Image ? 'thumb' : 'thumbnail') ?? ($m->type === MediaType::Image ? $m->url() : null);
    }
}
