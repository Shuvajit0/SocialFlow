<?php

namespace Database\Factories;

use App\Enums\WorkspaceRole;
use App\Models\User;
use App\Models\Workspace;
use Illuminate\Database\Eloquent\Factories\Factory;
use Illuminate\Support\Str;

/**
 * @extends Factory<Workspace>
 */
class WorkspaceFactory extends Factory
{
    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        $name = fake()->company();

        return [
            'name' => $name,
            'slug' => Str::slug($name).'-'.Str::lower(Str::random(6)),
            'owner_id' => User::factory(),
            'plan' => 'free',
            'settings' => [],
            'agent_paused' => false,
            'agent_daily_cap' => null,
        ];
    }

    /**
     * The owner always gets an `owner` membership, and this workspace becomes
     * their current one if they don't have one yet.
     */
    public function configure(): static
    {
        return $this->afterCreating(function (Workspace $workspace): void {
            $owner = $workspace->owner;

            $workspace->addMember($owner, WorkspaceRole::Owner);

            if ($owner->current_workspace_id === null) {
                $owner->switchWorkspace($workspace);
            }
        });
    }

    public function ownedBy(User $user): static
    {
        return $this->for($user, 'owner');
    }

    public function agentPaused(): static
    {
        return $this->state(fn () => ['agent_paused' => true]);
    }
}
