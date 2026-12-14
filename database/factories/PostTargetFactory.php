<?php

namespace Database\Factories;

use App\Enums\PostTargetStatus;
use App\Models\Channel;
use App\Models\Post;
use App\Models\PostTarget;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * Builds the post and channel in one workspace. Prefer passing an explicit
 * post and channel: `PostTarget::factory()->for($post)->for($channel)`.
 *
 * @extends Factory<PostTarget>
 */
class PostTargetFactory extends Factory
{
    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'post_id' => Post::factory(),
            'channel_id' => fn (array $attributes) => Channel::factory()->create([
                'workspace_id' => Post::acrossWorkspaces()->whereKey($attributes['post_id'])->value('workspace_id'),
            ]),
            'status' => PostTargetStatus::Pending,
        ];
    }

    public function queued(): static
    {
        return $this->state(fn () => ['status' => PostTargetStatus::Queued]);
    }
}
