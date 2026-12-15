<?php

namespace App\Events;

use App\Models\PostComment;
use Illuminate\Foundation\Events\Dispatchable;

/**
 * Someone commented on a post. $comment->internal comments must not reach clients.
 * Fired after the transaction commits; notification listeners come later.
 */
class PostCommented
{
    use Dispatchable;

    public function __construct(public PostComment $comment) {}
}
