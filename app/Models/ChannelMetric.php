<?php

namespace App\Models;

use App\Models\Concerns\BelongsToWorkspace;
use Carbon\CarbonImmutable;
use Database\Factories\ChannelMetricFactory;
use DateTimeInterface;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Casts\Attribute;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;
use LogicException;

/**
 * Daily account metrics of a channel (UTC date). Unique per (channel_id, date).
 *
 * @property int $id
 * @property int $workspace_id
 * @property int $channel_id
 * @property CarbonImmutable $date
 * @property int $followers
 * @property int $impressions
 * @property Carbon|null $created_at
 * @property Carbon|null $updated_at
 * @property-read Channel $channel
 */
#[Fillable(['channel_id', 'date', 'followers', 'impressions'])]
class ChannelMetric extends Model
{
    use BelongsToWorkspace;

    /** @use HasFactory<ChannelMetricFactory> */
    use HasFactory;

    protected static function booted(): void
    {
        static::saving(function (ChannelMetric $metric): void {
            if (! $metric->exists && $metric->workspace_id === null && $metric->channel_id !== null) {
                $metric->workspace_id = Channel::acrossWorkspaces()->whereKey($metric->channel_id)->value('workspace_id');
            }
        });

        static::creating(function (ChannelMetric $metric): void {
            $workspaceId = Channel::acrossWorkspaces()->whereKey($metric->channel_id)->value('workspace_id');

            if ($workspaceId === null || (int) $workspaceId !== (int) $metric->workspace_id) {
                throw new LogicException('A channel metric must belong to the same workspace as its channel.');
            }
        });
    }

    protected function casts(): array
    {
        return [
            'followers' => 'integer',
            'impressions' => 'integer',
        ];
    }

    /**
     * Stored as a plain "Y-m-d" string on every driver, so equality lookups
     * (updateOrCreate on channel_id + date) match on SQLite too.
     *
     * @return Attribute<CarbonImmutable, mixed>
     */
    protected function date(): Attribute
    {
        return Attribute::make(
            get: fn (?string $value) => $value === null ? null : CarbonImmutable::parse(substr($value, 0, 10), 'UTC'),
            set: fn (mixed $value) => CarbonImmutable::parse($value instanceof DateTimeInterface ? $value->format('Y-m-d') : (string) $value)->toDateString(),
        );
    }

    /**
     * @return BelongsTo<Channel, $this>
     */
    public function channel(): BelongsTo
    {
        return $this->belongsTo(Channel::class);
    }
}
