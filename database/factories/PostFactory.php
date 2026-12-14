<?php

namespace Database\Factories;

use App\Enums\PostSource;
use App\Enums\PostStatus;
use App\Models\Post;
use App\Models\Workspace;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<Post>
 */
class PostFactory extends Factory
{
    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'workspace_id' => Workspace::factory(),
            'content' => fake()->sentence(12),
            'status' => PostStatus::Draft,
            'scheduled_at' => null,
            'timezone' => 'UTC',
            'source' => PostSource::Manual,
        ];
    }

    public function scheduled(?\DateTimeInterface $at = null): static
    {
        return $this->state(fn () => [
            'status' => PostStatus::Scheduled,
            'scheduled_at' => $at ?? now()->addHour(),
        ]);
    }

    public function due(): static
    {
        return $this->scheduled(now()->subMinute());
    }
}
