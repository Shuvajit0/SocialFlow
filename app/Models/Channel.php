<?php

namespace App\Models;

use App\Enums\ChannelStatus;
use App\Enums\SocialProvider;
use App\Models\Concerns\BelongsToWorkspace;
use App\Services\Plans\PlanLimits;
use Database\Factories\ChannelFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Hidden;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Carbon;

/**
 * A connected social account / page. `workspace_id` is deliberately not fillable:
 * it is forced from the current workspace by BelongsToWorkspace.
 *
 * @property int $id
 * @property int $workspace_id
 * @property SocialProvider $provider
 * @property string $external_id
 * @property string|null $provider_user_id
 * @property string $name
 * @property string|null $avatar_source_url
 * @property string|null $avatar_path
 * @property string $access_token
 * @property string|null $refresh_token
 * @property Carbon|null $token_expires_at
 * @property ChannelStatus $status
 * @property bool $keep_active
 * @property Carbon|null $created_at
 * @property Carbon|null $updated_at
 */
#[Fillable(['provider', 'external_id', 'provider_user_id', 'name', 'avatar_source_url', 'access_token', 'refresh_token', 'token_expires_at', 'status'])]
#[Hidden(['access_token', 'refresh_token', 'avatar_source_url', 'avatar_path', 'provider_user_id'])]
class Channel extends Model
{
    use BelongsToWorkspace;

    /** @use HasFactory<ChannelFactory> */
    use HasFactory;

    protected $attributes = [
        'status' => 'active',
        'keep_active' => false,
    ];

    protected function casts(): array
    {
        return [
            'provider' => SocialProvider::class,
            'status' => ChannelStatus::class,
            'access_token' => 'encrypted',
            'refresh_token' => 'encrypted',
            'token_expires_at' => 'datetime',
            'keep_active' => 'boolean',
        ];
    }

    /**
     * Whether the access token has expired (or expires within the given margin).
     */
    public function isTokenExpired(int $marginSeconds = 0): bool
    {
        return $this->token_expires_at !== null
            && $this->token_expires_at->lte(now()->addSeconds($marginSeconds));
    }

    /**
     * Weekly queue slots.
     *
     * @return HasMany<TimeSlot, $this>
     */
    public function timeSlots(): HasMany
    {
        return $this->hasMany(TimeSlot::class)->orderBy('day_of_week')->orderBy('time');
    }

    /**
     * Daily account metrics.
     *
     * @return HasMany<ChannelMetric, $this>
     */
    public function metrics(): HasMany
    {
        return $this->hasMany(ChannelMetric::class)->orderBy('date');
    }

    public function markNeedsReconnect(): void
    {
        $this->forceFill(['status' => ChannelStatus::NeedsReconnect])->save();
    }

    /**
     * Beyond the workspace plan's channel limit (PlanLimits::lockedChannelIds).
     */
    public function isLockedByPlan(): bool
    {
        return app(PlanLimits::class)->isChannelLocked($this);
    }

    /**
     * Our stored copy of the avatar (GET /channels/{channel}/avatar), or null:
     * the UI then shows the channel's initials.
     */
    public function avatarUrl(): ?string
    {
        return $this->avatar_path === null
            ? null
            : route('channels.avatar', ['channel' => $this->id, 'v' => substr(md5($this->avatar_path), 0, 8)], absolute: false);
    }

    public function isActive(): bool
    {
        return $this->status === ChannelStatus::Active;
    }
}
