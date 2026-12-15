<?php

namespace Database\Factories;

use App\Models\Channel;
use App\Models\ChannelMetric;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<ChannelMetric>
 */
class ChannelMetricFactory extends Factory
{
    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'channel_id' => Channel::factory(),
            'date' => now()->toDateString(),
            'followers' => fake()->numberBetween(100, 20_000),
            'impressions' => fake()->numberBetween(100, 50_000),
        ];
    }
}
