<?php

namespace Database\Factories;

use App\Enums\WorkspaceRole;
use App\Models\Workspace;
use App\Models\WorkspaceInvitation;
use Illuminate\Database\Eloquent\Factories\Factory;
use Illuminate\Support\Str;

/**
 * @extends Factory<WorkspaceInvitation>
 */
class WorkspaceInvitationFactory extends Factory
{
    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'workspace_id' => Workspace::factory(),
            'invited_by' => null,
            'email' => fake()->unique()->safeEmail(),
            'role' => WorkspaceRole::Editor,
            'token_hash' => WorkspaceInvitation::hashToken(Str::random(40)),
            'expires_at' => now()->addDays(WorkspaceInvitation::VALID_DAYS),
            'accepted_at' => null,
            'accepted_by' => null,
        ];
    }

    /**
     * Use a known plain token (for building accept links in tests).
     */
    public function withToken(string $token): static
    {
        return $this->state(fn () => ['token_hash' => WorkspaceInvitation::hashToken($token)]);
    }

    public function expired(): static
    {
        return $this->state(fn () => ['expires_at' => now()->subMinute()]);
    }

    public function accepted(): static
    {
        return $this->state(fn () => ['accepted_at' => now()->subHour()]);
    }
}
