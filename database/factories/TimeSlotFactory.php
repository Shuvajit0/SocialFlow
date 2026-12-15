<?php

namespace Database\Factories;

use App\Models\Channel;
use App\Models\TimeSlot;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<TimeSlot>
 */
class TimeSlotFactory extends Factory
{
    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'channel_id' => Channel::factory(),
            'workspace_id' => fn (array $attributes) => Channel::acrossWorkspaces()->whereKey($attributes['channel_id'])->value('workspace_id'),
            'day_of_week' => fake()->numberBetween(0, 6),
            'time' => sprintf('%02d:00', fake()->numberBetween(8, 20)),
            'timezone' => 'UTC',
        ];
    }

    public function at(int $dayOfWeek, string $time, string $timezone = 'UTC'): static
    {
        return $this->state(fn () => ['day_of_week' => $dayOfWeek, 'time' => $time, 'timezone' => $timezone]);
    }
}
