<?php

namespace App\Models;

use App\Enums\AgentRunStatus;
use App\Models\Concerns\BelongsToWorkspace;
use Database\Factories\AgentRunFactory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Carbon;

/**
 * One goal given to the agent (docs/PLAN.md, "Agent mode"). The goal, plan
 * and steps are workspace data the user sees; they are never written to
 * system logs or the credit ledger.
 *
 * @property int $id
 * @property int $workspace_id
 * @property int|null $user_id
 * @property string $goal
 * @property int $requested_posts
 * @property string $mode
 * @property AgentRunStatus $status
 * @property array<string, mixed>|null $plan
 * @property string|null $stop_reason
 * @property int $token_budget
 * @property int $input_tokens
 * @property int $output_tokens
 * @property int $reserved_credits
 * @property int $credits_used
 * @property int $steps_count
 * @property Carbon|null $started_at
 * @property Carbon|null $finished_at
 * @property Carbon|null $created_at
 * @property Carbon|null $updated_at
 */
class AgentRun extends Model
{
    use BelongsToWorkspace;

    /** @use HasFactory<AgentRunFactory> */
    use HasFactory;

    public const MODE_ASSISTANT = 'assistant';

    public const STOP_MAX_STEPS = 'max_steps';

    public const STOP_TOKEN_BUDGET = 'token_budget';

    public const STOP_INSUFFICIENT_CREDITS = 'insufficient_credits';

    public const STOP_ANOMALY = 'anomaly';

    public const STOP_KILL_SWITCH = 'kill_switch';

    public const STOP_GLOBAL_DISABLE = 'global_disable';

    /** The workspace was suspended by a super admin. */
    public const STOP_SUSPENDED = 'suspended';

    public const STOP_ERROR = 'error';

    protected $guarded = ['id', 'workspace_id'];

    protected $attributes = [
        'mode' => self::MODE_ASSISTANT,
        'status' => 'queued',
    ];

    protected function casts(): array
    {
        return [
            'status' => AgentRunStatus::class,
            'plan' => 'array',
            'requested_posts' => 'integer',
            'token_budget' => 'integer',
            'input_tokens' => 'integer',
            'output_tokens' => 'integer',
            'reserved_credits' => 'integer',
            'credits_used' => 'integer',
            'steps_count' => 'integer',
            'started_at' => 'datetime',
            'finished_at' => 'datetime',
        ];
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    /**
     * @return HasMany<AgentStep, $this>
     */
    public function steps(): HasMany
    {
        return $this->hasMany(AgentStep::class)->orderBy('sequence');
    }

    /**
     * @return HasMany<Post, $this>
     */
    public function posts(): HasMany
    {
        return $this->hasMany(Post::class);
    }

    /**
     * The run's status as stored now (the model in hand may be stale).
     */
    public static function statusOf(int $id): ?AgentRunStatus
    {
        $value = static::acrossWorkspaces()->whereKey($id)->toBase()->value('status');

        return $value === null ? null : AgentRunStatus::from((string) $value);
    }

    public function isActive(): bool
    {
        return $this->status->isActive();
    }

    public function totalTokens(): int
    {
        return $this->input_tokens + $this->output_tokens;
    }

    /**
     * Merge keys into the plan JSON (does not save).
     *
     * @param  array<string, mixed>  $values
     */
    public function mergePlan(array $values): static
    {
        $this->plan = [...($this->plan ?? []), ...$values];

        return $this;
    }
}
