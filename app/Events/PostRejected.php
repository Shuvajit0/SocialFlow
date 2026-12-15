<?php

namespace App\Events;

use App\Models\Approval;
use App\Models\Post;
use App\Models\User;
use Illuminate\Foundation\Events\Dispatchable;

/**
 * An approver rejected a post; it is back in draft. The reason is in $approval->comment.
 * Fired after the transaction commits; notification listeners come later.
 */
class PostRejected
{
    use Dispatchable;

    public function __construct(public Post $post, public User $approver, public Approval $approval) {}
}
