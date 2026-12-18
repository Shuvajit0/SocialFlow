<?php

namespace App\Models;

use App\Enums\WorkspaceRole;
use App\Services\Billing\WorkspaceTrial;
use App\Services\Notifications\NotificationCleanup;
use Database\Factories\WorkspaceFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Laravel\Cashier\Billable;

/**
 * The tenant boundary. Not itself workspace-scoped; access is decided by membership.
 *
 * Also the Stripe customer (Cashier's Billable): billing is per workspace and
 * the billing owner is owner_id. Billing columns are never mass assignable;
 * App\Services\Billing\BillingSync sets them.
 *
 * @property int $id
 * @property string $name
 * @property string $slug
 * @property int $owner_id
 * @property string $plan
 * @property array<string, mixed>|null $settings
 * @property bool $agent_paused
 * @property int|null $agent_daily_cap
 * @property string|null $stripe_id
 * @property Carbon|null $trial_ends_at
 * @property Carbon|null $trial_reminded_at
 * @property Carbon|null $payment_failed_at
 * @property Carbon|null $billing_grace_ends_at
 * @property string|null $billing_unknown_price
 * @property Carbon|null $payment_method_due_at
 * @property string|null $plan_override admin comp plan (super-admin panel), until plan_override_ends_at
 * @property Carbon|null $plan_override_ends_at
 * @property string|null $plan_before_override the hand-set plan to return to when the override ends
 * @property Carbon|null $suspended_at publishing and the agent stop while set (super-admin panel); data stays
 * @property string|null $suspended_reason
 * @property array<string, mixed>|null $onboarding dashboard checklist progress (App\Services\Onboarding\Onboarding)
 * @property Carbon|null $created_at
 * @property Carbon|null $updated_at
 */
#[Fillable(['name', 'slug', 'plan', 'settings', 'agent_paused', 'agent_daily_cap'])]
class Workspace extends Model
{
    /** @use HasFactory<WorkspaceFactory> */
    use Billable, HasFactory;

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
            'trial_ends_at' => 'datetime',
            'trial_reminded_at' => 'datetime',
            'payment_failed_at' => 'datetime',
            'billing_grace_ends_at' => 'datetime',
            'payment_method_due_at' => 'datetime',
            'plan_override_ends_at' => 'datetime',
            'suspended_at' => 'datetime',
            'onboarding' => 'array',
        ];
    }

    /**
     * Create a workspace owned by the given user, with the owner membership
     * and the user's current workspace set. With $trial, the owner's one
     * card-free trial starts here if they haven't had it (WorkspaceTrial).
     */
    public static function createFor(User $owner, string $name, bool $trial = true): self
    {
        return DB::transaction(function () use ($owner, $name, $trial): self {
            $workspace = new self(['name' => $name]);
            $workspace->owner()->associate($owner);
            $workspace->save();

            $workspace->addMember($owner, WorkspaceRole::Owner);
            $owner->switchWorkspace($workspace);

            // The card-free trial, once per user (docs/PLAN.md, "Billing").
            if ($trial) {
                app(WorkspaceTrial::class)->startIfEligible($workspace, $owner);
            }

            return $workspace;
        });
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

    /**
     * Suspended by a super admin: nothing publishes and the agent is off.
     */
    public function isSuspended(): bool
    {
        return $this->suspended_at !== null;
    }

    /**
     * Read from the database, not a possibly stale model (queue jobs).
     */
    public static function suspendedById(int $id): bool
    {
        return static::query()->whereKey($id)->whereNotNull('suspended_at')->exists();
    }

    public function hasActivePlanOverride(): bool
    {
        return $this->plan_override !== null
            && $this->plan_override_ends_at !== null
            && $this->plan_override_ends_at->isFuture();
    }

    public function isBillingOwner(User $user): bool
    {
        return $user->id === $this->owner_id;
    }

    /**
     * Synced to the Stripe customer: the business name on invoices.
     */
    public function stripeName(): ?string
    {
        return $this->name;
    }

    /**
     * Invoices and Stripe's own emails go to the billing owner.
     */
    public function stripeEmail(): ?string
    {
        return $this->owner?->email;
    }
}
