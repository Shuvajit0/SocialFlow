<?php

namespace App\Models;

use App\Enums\WorkspaceRole;
use App\Services\Notifications\NotificationCleanup;
use Database\Factories\WorkspaceFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Carbon;
use Illuminate\Support\Str;

/**
 * The tenant boundary. Not itself workspace-scoped; access is decided by membership.
 *
 * @property int $id
 * @property string $name
 * @property string $slug
 * @property int $owner_id
 * @property string $plan
 * @property array<string, mixed>|null $settings
 * @property bool $agent_paused
 * @property int|null $agent_daily_cap
 * @property Carbon|null $created_at
 * @property Carbon|null $updated_at
 */
#[Fillable(['name', 'slug', 'plan', 'settings', 'agent_paused', 'agent_daily_cap'])]
class Workspace extends Model
{
    /** @use HasFactory<WorkspaceFactory> */
    use HasFactory;

    protected $attributes = [
        'plan' => 'free',
        'agent_paused' => false,
    ];

    protected static function booted(): void
    {
        static::creating(function (Workspace $workspace): void {
            if (blank($workspace->slug)) {
                $workspace->slug = Str::slug($workspace->name).'-'.Str::lower(Str::random(6));
            }
        });

        // The FK cascades too; this also covers connections without FK checks.
        static::deleting(fn (Workspace $workspace) => NotificationCleanup::forWorkspace($workspace->id));
    }

    protected function casts(): array
    {
        return [
            'settings' => 'array',
            'agent_paused' => 'boolean',
            'agent_daily_cap' => 'integer',
        ];
    }

    /**
     * Create a workspace owned by the given user, with the owner membership
     * and the user's current workspace set.
     */
    public static function createFor(User $owner, string $name): self
    {
        $workspace = new self(['name' => $name]);
        $workspace->owner()->associate($owner);
        $workspace->save();

        $workspace->addMember($owner, WorkspaceRole::Owner);
        $owner->switchWorkspace($workspace);

        return $workspace;
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function owner(): BelongsTo
    {
        return $this->belongsTo(User::class, 'owner_id');
    }

    /**
     * @return BelongsToMany<User, $this, WorkspaceMember>
     */
    public function users(): BelongsToMany
    {
        return $this->belongsToMany(User::class, 'workspace_user')
            ->using(WorkspaceMember::class)
            ->withPivot('role')
            ->withTimestamps();
    }

    /**
     * Channels are workspace-scoped, so this relation only returns rows while
     * this workspace is the current one (or with `acrossWorkspaces()`).
     *
     * @return HasMany<Channel, $this>
     */
    public function channels(): HasMany
    {
        return $this->hasMany(Channel::class);
    }

    /**
     * Workspace-scoped, like channels().
     *
     * @return HasMany<Post, $this>
     */
    public function posts(): HasMany
    {
        return $this->hasMany(Post::class);
    }

    public function addMember(User $user, WorkspaceRole $role = WorkspaceRole::Editor): void
    {
        $this->users()->syncWithoutDetaching([$user->getKey() => ['role' => $role->value]]);
    }

    public function hasMember(User $user): bool
    {
        return $this->users()->whereKey($user->getKey())->exists();
    }
}
