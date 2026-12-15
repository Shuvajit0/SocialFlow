<?php

namespace App\Http\Controllers;

use App\Enums\WorkspaceRole;
use App\Events\PostCommented;
use App\Http\Controllers\Concerns\ChecksWorkspaceRole;
use App\Models\Post;
use App\Models\PostComment;
use App\Support\CurrentWorkspace;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;

/**
 * Post comment thread (internal notes). Any member may comment, clients
 * included; only team members may mark a comment internal (hidden from clients).
 */
class PostCommentController extends Controller
{
    use ChecksWorkspaceRole;

    public function store(Request $request, Post $post): RedirectResponse
    {
        $workspace = app(CurrentWorkspace::class)->get() ?? abort(404);
        Gate::authorize('commentOnPosts', $workspace);

        $role = $this->role($request);
        abort_unless($post->isVisibleTo($role), 404);

        $data = $request->validate([
            'body' => ['required', 'string', 'max:5000'],
            'internal' => ['sometimes', 'boolean'],
        ], [
            'body.required' => 'Write a comment first.',
        ]);

        $comment = PostComment::create([
            'post_id' => $post->id,
            'user_id' => $request->user()->id,
            'body' => trim($data['body']),
            'internal' => $role !== WorkspaceRole::Client && (bool) ($data['internal'] ?? false),
        ]);

        PostCommented::dispatch($comment);

        return back();
    }
}
