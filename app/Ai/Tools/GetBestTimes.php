<?php

namespace App\Ai\Tools;

use App\Models\AgentRun;
use App\Models\Channel;
use App\Services\Agent\Exceptions\ToolRefused;
use App\Services\Analytics\PostInsights;
use Illuminate\Contracts\JsonSchema\JsonSchema;

/**
 * Best weekday / hour slots for a channel from its own engagement history.
 */
class GetBestTimes extends AgentTool
{
    public function __construct(protected PostInsights $insights) {}

    public function name(): string
    {
        return 'get_best_times';
    }

    public function description(): string
    {
        return 'Best times to post on a channel (weekday 0 = Sunday, hour in the given timezone), from past engagement. Empty when there is not enough data.';
    }

    public function schema(JsonSchema $schema): array
    {
        return [
            'channel_id' => $schema->integer()->required(),
        ];
    }

    public function execute(array $input, AgentRun $run): array
    {
        $channel = Channel::query()->find($this->int($input, 'channel_id', 0)) ?? throw new ToolRefused('Unknown channel id.');
        $timezone = $run->user?->timezone ?: 'UTC';
        $result = $this->insights->suggestionsFor($channel, $timezone);

        return [
            'channel_id' => $channel->id,
            'timezone' => $timezone,
            'based_on' => $result['source'],
            'slots' => array_map(fn (array $slot) => [
                'day_of_week' => $slot['day_of_week'],
                'time' => $slot['time'],
            ], array_slice($result['slots'], 0, 5)),
        ];
    }
}
