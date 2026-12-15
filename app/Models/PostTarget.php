<?php

namespace App\Models;

use App\Enums\PostTargetStatus;
use App\Models\Concerns\BelongsToWorkspace;
use Database\Factories\PostTargetFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Carbon;
use LogicException;

/**
 * The result of one post on one channel. `locked_at` + `job_uuid` +
 * `publish_started_at` drive the crash recovery described in docs/PLAN.md.
 *
 * @property int $id
 * @property int $workspace_id
 * @property int $post_id
 * @property int $channel_id
 * @property string|null $override_content
 * @property array<string, mixed>|null $settings
 * @property PostTargetStatus $status
 * @property string|null $external_post_id
 * @property string|null $url
 * @property string|null $error
 * @property int $attempts
 * @property Carbon|null $locked_at
 * @property string|null $job_uuid
 * @property Carbon|null $publish_started_at
 * @property Carbon|null $published_at
 * @property Carbon|null $created_at
 * @property Carbon|null $updated_at
 * @property-read Post $post
 * @property-read Channel $channel
 */
#[Fillable(['post_id', 'channel_id', 'override_content', 'settings', 'status'])]
class PostTarget extends Model
{
    use BelongsToWorkspace;

    /** @use HasFactory<PostTargetFactory> */
    use HasFactory;

    protected $attributes = [
        'status' => 'pending',
        'attempts' => 0,
    ];

    protected static function booted(): void
    {
        // `saving` fires before BelongsToWorkspace's `creating` check, so a target
        // created without a current workspace inherits the post's workspace.
        static::saving(function (PostTarget $target): void {
            if (! $target->exists && $target->workspace_id === null && $target->post_id !== null) {
                $target->workspace_id = Post::acrossWorkspaces()->whereKey($target->post_id)->value('workspace_id');
            }
        });

        // Tenant isolation: post, channel and target must share one workspace.
        static::creating(function (PostTarget $target): void {
            $postWorkspace = Post::acrossWorkspaces()->whereKey($target->post_id)->value('workspace_id');
            $channelWorkspace = Channel::acrossWorkspaces()->whereKey($target->channel_id)->value('workspace_id');

            if ($postWorkspace === null || (int) $postWorkspace !== (int) $target->workspace_id
                || $channelWorkspace === null || (int) $channelWorkspace !== (int) $target->workspace_id) {
                throw new LogicException('A post target must belong to the same workspace as its post and channel.');
            }
        });
    }

    protected function casts(): array
    {
        return [
            'settings' => 'array',
            'status' => PostTargetStatus::class,
            'attempts' => 'integer',
            'locked_at' => 'datetime',
            'publish_started_at' => 'datetime',
            'published_at' => 'datetime',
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
     * @return BelongsTo<Channel, $this>
     */
    public function channel(): BelongsTo
    {
        return $this->belongsTo(Channel::class);
    }

    /**
     * Metric snapshots, oldest first.
     *
     * @return HasMany<PostMetric, $this>
     */
    public function metrics(): HasMany
    {
        return $this->hasMany(PostMetric::class)->orderBy('captured_at');
    }

    /**
     * The text to publish on this channel.
     */
    public function content(): string
    {
        return $this->override_content ?? $this->post->content;
    }

    /**
     * Update the row only while the given job still owns it (job_uuid matches).
     * Returns false when another job has taken over; the caller must then stop.
     *
     * @param  array<string, mixed>  $attributes
     */
    public function updateIfOwnedBy(string $jobUuid, array $attributes, ?callable $constrain = null): bool
    {
        $query = static::acrossWorkspaces()
            ->whereKey($this->getKey())
            ->where('job_uuid', $jobUuid);

        if ($constrain !== null) {
            $constrain($query);
        }

        $updated = $query->update($attributes) === 1;

        if ($updated) {
            $this->refresh();
        }

        return $updated;
    }
}
