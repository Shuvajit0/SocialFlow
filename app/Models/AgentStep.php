<?php

namespace App\Models;

use App\Models\Concerns\BelongsToWorkspace;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;

/**
 * One tool call of an agent run (audit log the user sees). input / output
 * are cleared after config('agent.prune_days') by agent:prune.
 *
 * @property int $id
 * @property int $workspace_id
 * @property int $agent_run_id
 * @property int $sequence
 * @property string $tool
 * @property array<string, mixed>|null $input
 * @property array<string, mixed>|null $output
 * @property string $status
 * @property int $duration_ms
 * @property Carbon|null $created_at
 */
class AgentStep extends Model
{
    use BelongsToWorkspace;

    public const STATUS_OK = 'ok';

    public const STATUS_REFUSED = 'refused';

    public const STATUS_ERROR = 'error';

    public const UPDATED_AT = null;

    protected $guarded = ['id', 'workspace_id'];

    protected function casts(): array
    {
        return [
            'input' => 'array',
            'output' => 'array',
            'sequence' => 'integer',
            'duration_ms' => 'integer',
        ];
    }

    /**
     * @return BelongsTo<AgentRun, $this>
     */
    public function run(): BelongsTo
    {
        return $this->belongsTo(AgentRun::class, 'agent_run_id');
    }
}
