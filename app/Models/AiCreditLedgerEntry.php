<?php

namespace App\Models;

use App\Models\Concerns\BelongsToWorkspace;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Carbon;

/**
 * One AI call's credits: reserved before the call, then charged (real tokens)
 * or refunded. Holds no prompt or answer text.
 *
 * @property int $id
 * @property int $workspace_id
 * @property int $balance_id
 * @property int|null $user_id
 * @property int|null $agent_run_id
 * @property string $type
 * @property string $action
 * @property string $status
 * @property int $reserved_credits
 * @property int $credits
 * @property string|null $provider
 * @property string|null $model
 * @property int|null $input_tokens
 * @property int|null $output_tokens
 * @property string|null $error
 * @property Carbon|null $created_at
 * @property Carbon|null $updated_at
 */
class AiCreditLedgerEntry extends Model
{
    use BelongsToWorkspace;

    public const STATUS_RESERVED = 'reserved';

    public const STATUS_CHARGED = 'charged';

    public const STATUS_REFUNDED = 'refunded';

    public const TYPE_TEXT = 'text';

    public const TYPE_IMAGE = 'image';

    protected $table = 'ai_credit_ledger';

    protected $guarded = ['id', 'workspace_id'];

    protected function casts(): array
    {
        return [
            'reserved_credits' => 'integer',
            'credits' => 'integer',
            'input_tokens' => 'integer',
            'output_tokens' => 'integer',
        ];
    }
}
