<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Http\Requests\Admin\AdminActionRequest;
use App\Models\Post;
use App\Services\Admin\AdminActions;
use Illuminate\Http\JsonResponse;

/**
 * Post content is never part of the panel's pages; reading one post's text
 * is a separate, audited action (JSON for the "Show content" dialog).
 */
class AdminPostContentController extends Controller
{
    public function __invoke(AdminActionRequest $request, int $post, AdminActions $actions): JsonResponse
    {
        $model = Post::acrossWorkspaces()->findOrFail($post);

        return response()->json($actions->viewPostContent($request->user(), $model, $request->reason()));
    }
}
