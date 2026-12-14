<?php

namespace App\Http\Controllers;

use App\Http\Controllers\Concerns\ChecksWorkspaceRole;
use App\Models\Media;
use App\Models\Post;
use App\Services\Media\PostMediaAttacher;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;

/**
 * Attach / detach media on a post. Post and media are resolved through the
 * workspace scope, so another workspace's rows are a 404.
 */
class PostMediaController extends Controller
{
    use ChecksWorkspaceRole;

    public function store(Request $request, Post $post, PostMediaAttacher $attacher): RedirectResponse
    {
        abort_unless($this->canEditContent($request), 403);

        $data = $request->validate([
            'media_ids' => ['required', 'array', 'min:1', 'max:20'],
            'media_ids.*' => ['integer'],
        ]);

        $attacher->attach($post, $data['media_ids']);

        return back()->with('status', 'Media attached.');
    }

    public function destroy(Request $request, Post $post, Media $media, PostMediaAttacher $attacher): RedirectResponse
    {
        abort_unless($this->canEditContent($request), 403);

        $attacher->detach($post, $media);

        return back()->with('status', 'Media detached.');
    }
}
