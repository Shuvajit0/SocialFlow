<?php

namespace Database\Factories;

use App\Models\PostMetric;
use App\Models\PostTarget;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * Pass the target: `PostMetric::factory()->for($target, 'postTarget')`.
 * workspace_id and channel_id are copied from it.
 *
 * @extends Factory<PostMetric>
 */
class PostMetricFactory extends Factory
{
    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        $reach = fake()->numberBetween(100, 5000);

        return [
            'post_target_id' => PostTarget::factory(),
            'checkpoint' => null,
            'likes' => (int) round($reach * 0.05),
            'comments' => (int) round($reach * 0.005),
            'shares' => (int) round($reach * 0.003),
            'impressions' => (int) round($reach * 1.3),
            'reach' => $reach,
            'clicks' => (int) round($reach * 0.02),
            'captured_at' => now(),
            'bucket_at' => now()->startOfSecond(),
        ];
    }
}
