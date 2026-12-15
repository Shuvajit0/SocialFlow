<?php

namespace App\Models;

use App\Enums\MetricCheckpoint;
use App\Models\Concerns\BelongsToWorkspace;
use Database\Factories\PostMetricFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;
use LogicException;

/**
 * A snapshot of one post target's metrics. Unique per (post_target_id, bucket_at).
 *
 * @property int $id
 * @property int $workspace_id
 * @property int $post_target_id
 * @property int $channel_id
 * @property MetricCheckpoint|null $checkpoint
 * @property int $likes
 * @property int $comments
 * @property int $shares
 * @property int $impressions
 * @property int $reach
 * @property int $clicks
 * @property Carbon $captured_at
 * @property Carbon $bucket_at
 * @property Carbon|null $created_at
 * @property Carbon|null $updated_at
 * @property-read PostTarget $postTarget
 * @property-read Channel $channel
 */
#[Fillable(['post_target_id', 'channel_id', 'checkpoint', 'likes', 'comments', 'shares', 'impressions', 'reach', 'clicks', 'captured_at', 'bucket_at'])]
class PostMetric extends Model
{
    use BelongsToWorkspace;

    /** @use HasFactory<PostMetricFactory> */
    use HasFactory;

    public const COUNTERS = ['likes', 'comments', 'shares', 'impressions', 'reach', 'clicks'];

    protected static function booted(): void
    {
        static::saving(function (PostMetric $metric): void {
            if ($metric->exists || $metric->post_target_id === null) {
                return;
            }

            $target = PostTarget::acrossWorkspaces()->whereKey($metric->post_target_id)->first(['workspace_id', 'channel_id']);
            $metric->workspace_id ??= $target?->workspace_id;
            $metric->channel_id ??= $target?->channel_id;
        });

        // Tenant isolation: the snapshot must belong to its target's workspace and channel.
        static::creating(function (PostMetric $metric): void {
            $target = PostTarget::acrossWorkspaces()->whereKey($metric->post_target_id)->first(['workspace_id', 'channel_id']);

            if ($target === null || (int) $target->workspace_id !== (int) $metric->workspace_id
                || (int) $target->channel_id !== (int) $metric->channel_id) {
                throw new LogicException('A post metric must belong to the same workspace and channel as its post target.');
            }
        });
    }

    protected function casts(): array
    {
        return [
            'checkpoint' => MetricCheckpoint::class,
            'likes' => 'integer',
            'comments' => 'integer',
            'shares' => 'integer',
            'impressions' => 'integer',
            'reach' => 'integer',
            'clicks' => 'integer',
            'captured_at' => 'datetime',
            'bucket_at' => 'datetime',
        ];
    }

    public function engagements(): int
    {
        return $this->likes + $this->comments + $this->shares;
    }

    /**
     * @return BelongsTo<PostTarget, $this>
     */
    public function postTarget(): BelongsTo
    {
        return $this->belongsTo(PostTarget::class);
    }

    /**
     * @return BelongsTo<Channel, $this>
     */
    public function channel(): BelongsTo
    {
        return $this->belongsTo(Channel::class);
    }
}
