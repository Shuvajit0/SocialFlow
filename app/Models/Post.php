<?php

namespace App\Models;

use App\Enums\PostSource;
use App\Enums\PostStatus;
use App\Enums\PostTargetStatus;
use App\Enums\WorkspaceRole;
use App\Events\PostPublishFailed;
use App\Models\Concerns\BelongsToWorkspace;
use App\Observers\PostObserver;
use Carbon\CarbonImmutable;
use Database\Factories\PostFactory;
use DateTimeInterface;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\ObservedBy;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Casts\Attribute;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Date;
use Illuminate\Support\Facades\DB;

/**
 * Post content; one post goes to many channels through post_targets.
 *
 * `scheduled_at` is always stored in UTC. `timezone` only records the zone the
 * user scheduled in, for display and input (see scheduleFor / scheduledAtLocal).
 *
 * @property int $id
 * @property int $workspace_id
 * @property int|null $author_id
 * @property string $content
 * @property PostStatus $status
 * @property CarbonImmutable|null $scheduled_at
 * @property string $timezone
 * @property PostSource $source
 * @property int|null $agent_run_id
 * @property string|null $group_uuid
 * @property Carbon|null $created_at
 * @property Carbon|null $updated_at
 */
#[ObservedBy(PostObserver::class)]
#[Fillable(['author_id', 'content', 'status', 'scheduled_at', 'timezone', 'source', 'agent_run_id', 'group_uuid'])]
class Post extends Model
{
    use BelongsToWorkspace;

    /** @use HasFactory<PostFactory> */
    use HasFactory;

    protected $attributes = [
        'status' => 'draft',
        'timezone' => 'UTC',
        'source' => 'manual',
    ];

    protected function casts(): array
    {
        return [
            'status' => PostStatus::class,
            'source' => PostSource::class,
        ];
    }

    /**
     * Normalizes every write to UTC: a Carbon in any zone is converted, a plain
     * string is read as UTC (the app timezone).
     */
    protected function scheduledAt(): Attribute
    {
        return Attribute::make(
            get: fn (?string $value) => $value === null ? null : CarbonImmutable::parse($value, 'UTC'),
            set: fn (DateTimeInterface|string|null $value) => $value === null
                ? null
                : Date::parse($value)->utc()->format($this->getDateFormat()),
        );
    }

    /**
     * Schedule from a wall-clock time in the user's timezone.
     */
    public function scheduleFor(string $localDateTime, string $timezone): static
    {
        $this->timezone = $timezone;
        $this->scheduled_at = CarbonImmutable::parse($localDateTime, $timezone);

        return $this;
    }

    public function isEditable(): bool
    {
        return $this->status->isEditable();
    }

    public function scheduledAtLocal(): ?CarbonImmutable
    {
        return $this->scheduled_at?->setTimezone($this->timezone);
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function author(): BelongsTo
    {
        return $this->belongsTo(User::class, 'author_id');
    }

    /**
     * Attached media, in order. Attach / detach through
     * App\Services\Media\PostMediaAttacher so expiry and workspace checks run.
     *
     * @return BelongsToMany<Media, $this>
     */
    public function media(): BelongsToMany
    {
        return $this->belongsToMany(Media::class, 'media_post')
            ->withPivot('order')
            ->withTimestamps()
            ->orderByPivot('order');
    }

    /**
     * @return HasMany<PostTarget, $this>
     */
    public function targets(): HasMany
    {
        return $this->hasMany(PostTarget::class);
    }

    /**
     * Approval history, oldest first.
     *
     * @return HasMany<Approval, $this>
     */
    public function approvals(): HasMany
    {
        return $this->hasMany(Approval::class)->orderBy('id');
    }

    /**
     * @return HasMany<PostComment, $this>
     */
    public function comments(): HasMany
    {
        return $this->hasMany(PostComment::class)->orderBy('id');
    }

    /**
     * Posts the user may see in the current workspace: clients never see drafts.
     *
     * @param  Builder<static>  $query
     */
    public function scopeVisibleTo(Builder $query, ?WorkspaceRole $role): void
    {
        if ($role === WorkspaceRole::Client) {
            $query->where($this->qualifyColumn('status'), '!=', PostStatus::Draft->value);
        }
    }

    public function isVisibleTo(?WorkspaceRole $role): bool
    {
        return $role !== WorkspaceRole::Client || $this->status !== PostStatus::Draft;
    }

    /**
     * Optimistic-lock token for approve / reject. Built from updated_at plus
     * everything an approver reviews (status, time, text, targets, media), so
     * it also changes when an edit lands within the same second or only
     * touches targets or media (which does not bump the post's updated_at).
     */
    public function version(): string
    {
        $targets = DB::table('post_targets')
            ->where('post_id', $this->getKey())
            ->orderBy('channel_id')
            ->get(['channel_id', 'override_content'])
            ->map(fn (object $t) => $t->channel_id.':'.($t->override_content ?? ''))
            ->implode("\x1f");

        $media = DB::table('media_post')
            ->where('post_id', $this->getKey())
            ->orderBy('order')
            ->pluck('media_id')
            ->implode(',');

        return substr(hash('sha256', implode("\x1e", [
            (string) $this->getRawOriginal('updated_at'),
            $this->status->value,
            (string) $this->getRawOriginal('scheduled_at'),
            $this->content,
            $targets,
            $media,
        ])), 0, 32);
    }

    /**
     * Recompute the post status from its targets once publishing has started.
     *
     * - all published -> published
     * - all done (published/failed), mixed -> partially_published
     * - all failed -> failed
     * - anything queued / publishing / unknown -> stays publishing
     *
     * Moving into failed / partially_published fires PostPublishFailed (once).
     */
    public function refreshPublishStatus(): PostStatus
    {
        $previous = null;

        $status = DB::transaction(function () use (&$previous): PostStatus {
            /** @var Post|null $post */
            $post = static::acrossWorkspaces()->lockForUpdate()->find($this->getKey());

            $recomputable = [PostStatus::Publishing, PostStatus::Published, PostStatus::PartiallyPublished, PostStatus::Failed];

            if ($post === null || ! in_array($post->status, $recomputable, true)) {
                return $post->status ?? $this->status;
            }

            $statuses = PostTarget::acrossWorkspaces()
                ->where('post_id', $post->getKey())
                ->pluck('status');

            if ($statuses->isEmpty()) {
                return $post->status;
            }

            $previous = $post->status;
            $published = $statuses->filter(fn (PostTargetStatus $s) => $s === PostTargetStatus::Published)->count();
            $allDone = $statuses->every(fn (PostTargetStatus $s) => $s->isTerminal());

            $post->status = match (true) {
                ! $allDone => PostStatus::Publishing,
                $published === $statuses->count() => PostStatus::Published,
                $published === 0 => PostStatus::Failed,
                default => PostStatus::PartiallyPublished,
            };
            $post->save();

            return $post->status;
        });

        $this->status = $status;
        $this->syncOriginalAttribute('status');

        if ($previous !== null && $previous !== $status && in_array($status, [PostStatus::Failed, PostStatus::PartiallyPublished], true)) {
            PostPublishFailed::dispatch($this, $status);
        }

        return $status;
    }
}
