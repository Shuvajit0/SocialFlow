<?php

namespace App\Events;

use App\Models\Approval;
use App\Models\Post;
use App\Models\User;
use Illuminate\Foundation\Events\Dispatchable;

/**
 * An approver approved a post; it is now scheduled (or publishing).
 * Fired after the transaction commits; notification listeners come later.
 */
class PostApproved
{
    use Dispatchable;

    public function __construct(public Post $post, public User $approver, public Approval $approval) {}
}
