<?php

namespace App\Http\Controllers;

use App\Models\Channel;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;
use Symfony\Component\HttpFoundation\Response;

/**
 * GET /channels/{channel}/avatar: our stored copy of a channel's avatar
 * (StoreChannelAvatar). Same origin, so the CSP's img-src needs no social
 * CDN. The channel binding is workspace-scoped: another workspace's channel
 * is a 404.
 */
class ChannelAvatarController extends Controller
{
    public function __invoke(Request $request, Channel $channel): Response
    {
        abort_if($channel->avatar_path === null, 404);

        $disk = Storage::disk((string) config('media.disk'));
        abort_unless($disk->exists($channel->avatar_path), 404);

        $etag = '"'.substr(md5($channel->avatar_path), 0, 16).'"';

        if ($request->headers->get('If-None-Match') === $etag) {
            return response()->noContent(304)->setEtag(trim($etag, '"'))->setPrivate();
        }

        return $disk->response($channel->avatar_path, null, [
            'Content-Type' => 'image/webp',
            'Cache-Control' => 'private, max-age=86400',
            'ETag' => $etag,
            'X-Content-Type-Options' => 'nosniff',
        ]);
    }
}
