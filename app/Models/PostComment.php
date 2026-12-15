<?php

namespace App\Models;

use App\Models\Concerns\BelongsToWorkspace;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;

/**
 * Comment in a post's thread. `internal` comments are hidden from clients.
 *
 * @property int $id
 * @property int $workspace_id
 * @property int $post_id
 * @property int|null $user_id
 * @property string $body
 * @property bool $internal
 * @property Carbon|null $created_at
 * @property Carbon|null $updated_at
 */
#[Fillable(['post_id', 'user_id', 'body', 'internal'])]
class PostComment extends Model
{
    use BelongsToWorkspace;

    protected $attributes = [
        'internal' => false,
    ];

    protected function casts(): array
    {
        return [
            'internal' => 'boolean',
        ];
    }

    /**
     * @return BelongsTo<Post, $this>
     */
    public function post(): BelongsTo
    {
        return $this->belongsTo(Post::class);
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }
}
