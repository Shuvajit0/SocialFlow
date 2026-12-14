<?php

namespace Database\Factories;

use App\Enums\MediaStatus;
use App\Enums\MediaType;
use App\Models\Media;
use App\Models\Workspace;
use Illuminate\Database\Eloquent\Factories\Factory;
use Illuminate\Support\Str;

/**
 * @extends Factory<Media>
 */
class MediaFactory extends Factory
{
    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'workspace_id' => Workspace::factory(),
            'disk' => config('media.disk'),
            'path' => 'workspaces/test/media/'.Str::uuid().'.jpg',
            'original_name' => fake()->word().'.jpg',
            'mime' => 'image/jpeg',
            'type' => MediaType::Image,
            'size' => 1024,
            'status' => MediaStatus::Ready,
            'expires_at' => now()->addDays(7),
        ];
    }

    public function pending(): static
    {
        return $this->state(fn () => ['status' => MediaStatus::Pending]);
    }

    public function video(): static
    {
        return $this->state(fn () => [
            'path' => 'workspaces/test/media/'.Str::uuid().'.mp4',
            'original_name' => fake()->word().'.mp4',
            'mime' => 'video/mp4',
            'type' => MediaType::Video,
        ]);
    }
}
