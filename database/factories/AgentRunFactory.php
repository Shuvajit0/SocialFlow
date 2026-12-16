<?php

namespace Database\Factories;

use App\Enums\AgentRunStatus;
use App\Models\AgentRun;
use App\Models\Workspace;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<AgentRun>
 */
class AgentRunFactory extends Factory
{
    protected $model = AgentRun::class;

    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'workspace_id' => Workspace::factory(),
            'user_id' => null,
            'goal' => 'Three posts about the winter menu',
            'requested_posts' => 3,
            'status' => AgentRunStatus::Queued,
            'token_budget' => 40000,
        ];
    }
}
