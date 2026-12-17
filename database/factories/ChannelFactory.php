<?php

namespace Database\Factories;

use App\Enums\ChannelStatus;
use App\Enums\SocialProvider;
use App\Models\Channel;
use App\Models\Workspace;
use Illuminate\Database\Eloquent\Factories\Factory;
use Illuminate\Support\Str;

/**
 * Note: if a current workspace is set, BelongsToWorkspace forces it on create,
 * overriding the factory's `workspace_id`.
 *
 * @extends Factory<Channel>
 */
class ChannelFactory extends Factory
{
    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'workspace_id' => Workspace::factory(),
            'provider' => fake()->randomElement([
                SocialProvider::Facebook,
                SocialProvider::Instagram,
                SocialProvider::LinkedIn,
            ]),
            'external_id' => (string) fake()->unique()->numerify('##########'),
            'name' => fake()->company(),
            'avatar_source_url' => null,
            'provider_user_id' => null,
            'access_token' => 'access-'.Str::random(40),
            'refresh_token' => 'refresh-'.Str::random(40),
            'token_expires_at' => now()->addDays(60),
            'status' => ChannelStatus::Active,
        ];
    }

    public function provider(SocialProvider $provider): static
    {
        return $this->state(fn () => ['provider' => $provider]);
    }

    public function expired(): static
    {
        return $this->state(fn () => ['token_expires_at' => now()->subHour()]);
    }

    public function needsReconnect(): static
    {
        return $this->state(fn () => ['status' => ChannelStatus::NeedsReconnect]);
    }
}
