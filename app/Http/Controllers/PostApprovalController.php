<?php

namespace App\Http\Controllers;

use App\Enums\PostStatus;
use App\Http\Controllers\Concerns\ChecksWorkspaceRole;
use App\Http\Presenters\PostPresenter;
use App\Models\Post;
use App\Models\Workspace;
use App\Services\Posts\PostApprovals;
use App\Support\CurrentWorkspace;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Inertia\Inertia;
use Inertia\Response;

/**
 * The Needs approval page and the approve / reject actions.
 *
 * Approve and reject answer JSON (the page calls them with fetch): 422 for
 * input errors, 409 when the post changed since the reviewer opened it.
 */
class PostApprovalController extends Controller
{
    use ChecksWorkspaceRole;

    public function index(Request $request, PostPresenter $presenter): Response
    {
        $workspace = $this->workspace();
        Gate::authorize('approvePosts', $workspace);

        $posts = Post::query()
            ->where('status', PostStatus::PendingApproval)
            ->with(['targets.channel', 'author:id,name', 'media' => fn ($q) => $q->withTrashed()])
            ->orderByRaw('case when scheduled_at is null then 1 else 0 end')
            ->orderBy('scheduled_at')
            ->orderBy('id')
            ->get()
            ->map(fn (Post $post) => $presenter->review($post, $request->user(), $workspace));

        return Inertia::render('approvals/index', [
            'posts' => $posts,
            'userTimezone' => $request->user()->timezone ?: 'UTC',
        ]);
    }

    public function approve(Request $request, Post $post, PostApprovals $approvals): JsonResponse
    {
        $workspace = $this->workspace();
        Gate::authorize('decidePost', [$workspace, $post]);

        $data = $request->validate([
            'post_version' => ['required', 'string', 'max:64'],
            'publish_now' => ['sometimes', 'boolean'],
            'scheduled_at' => ['nullable', 'date_format:Y-m-d\TH:i'],
            'timezone' => ['nullable', 'timezone:all'],
        ]);

        $post = $approvals->approve(
            post: $post,
            approver: $request->user(),
            version: $data['post_version'],
            publishNow: (bool) ($data['publish_now'] ?? false),
            scheduledAtLocal: $data['scheduled_at'] ?? null,
            timezone: $data['timezone'] ?? null,
        );

        return response()->json([
            'status' => $post->status->value,
            'message' => $post->status === PostStatus::Scheduled
                ? 'Approved. Scheduled for '.$post->scheduledAtLocal()?->format('M j, Y g:i A').' ('.$post->timezone.').'
                : 'Approved. Publishing now.',
        ]);
    }

    public function reject(Request $request, Post $post, PostApprovals $approvals): JsonResponse
    {
        $workspace = $this->workspace();
        Gate::authorize('decidePost', [$workspace, $post]);

        $data = $request->validate([
            'post_version' => ['required', 'string', 'max:64'],
            'comment' => ['required', 'string', 'max:5000'],
        ], [
            'comment.required' => 'Say what needs to change.',
        ]);

        $post = $approvals->reject($post, $request->user(), $data['post_version'], trim($data['comment']));

        return response()->json([
            'status' => $post->status->value,
            'message' => 'Rejected. The post is back in draft.',
        ]);
    }

    protected function workspace(): Workspace
    {
        return app(CurrentWorkspace::class)->get() ?? abort(404);
    }
}
