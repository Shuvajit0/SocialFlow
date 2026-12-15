<?php

namespace App\Events;

use App\Enums\PostStatus;
use App\Models\Post;
use Illuminate\Foundation\Events\Dispatchable;

/**
 * Publishing finished and at least one target failed: the post just moved to
 * `failed` or `partially_published` (fired once, on the transition).
 */
class PostPublishFailed
{
    use Dispatchable;

    public function __construct(public Post $post, public PostStatus $status) {}
}
