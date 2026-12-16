<?php

namespace App\Models;

use App\Models\Concerns\BelongsToWorkspace;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Carbon;

/**
 * The workspace's brand context for AI prompts.
 *
 * @property int $id
 * @property int $workspace_id
 * @property string|null $voice
 * @property string|null $audience
 * @property string|null $do_dont
 * @property Carbon|null $created_at
 * @property Carbon|null $updated_at
 */
#[Fillable(['voice', 'audience', 'do_dont'])]
class BrandProfile extends Model
{
    use BelongsToWorkspace;

    public function isEmpty(): bool
    {
        return blank($this->voice) && blank($this->audience) && blank($this->do_dont);
    }

    /**
     * @return array{voice: string, audience: string, do_dont: string}
     */
    public function toFormArray(): array
    {
        return [
            'voice' => (string) $this->voice,
            'audience' => (string) $this->audience,
            'do_dont' => (string) $this->do_dont,
        ];
    }
}
