<?php

namespace App\Ai\Tools;

use App\Enums\ChannelStatus;
use App\Models\AgentRun;
use App\Models\BrandProfile;
use App\Models\Channel;
use App\Models\Workspace;
use App\Services\Agent\BrandExamples;
use App\Services\Agent\Exceptions\ToolRefused;
use App\Services\Plans\PlanLimits;
use App\Services\Posts\PostValidator;
use Illuminate\Contracts\JsonSchema\JsonSchema;

/**
 * Brand voice, audience, do / don't, the workspace's channels and the
 * channels' brand examples (style to follow, not to copy).
 */
class GetBrandProfile extends AgentTool
{
    public function __construct(protected BrandExamples $examples, protected PostValidator $validator, protected PlanLimits $plans) {}

    public function name(): string
    {
        return 'get_brand_profile';
    }

    public function description(): string
    {
        return 'Brand voice, audience, do / don\'t list, the channels you can post to (ids, platform, character limit) and example posts in the brand\'s style. Pass channel_id for up to 10 examples of one channel.';
    }

    public function schema(JsonSchema $schema): array
    {
        return [
            'channel_id' => $schema->integer()->description('Only this channel\'s examples (optional).'),
        ];
    }

    public function execute(array $input, AgentRun $run): array
    {
        $workspace = Workspace::find($run->workspace_id);
        $locked = $workspace === null ? [] : $this->plans->lockedChannelIds($workspace);

        // Locked channels (beyond the plan's limit) take no agent drafts.
        $channels = Channel::query()->where('status', ChannelStatus::Active)->whereKeyNot($locked)->orderBy('id')->get();
        $only = $this->int($input, 'channel_id');

        if ($only !== null && ! $channels->contains('id', $only)) {
            throw new ToolRefused('Unknown channel id.');
        }

        $brand = BrandProfile::query()->first();

        return [
            'brand' => $brand?->toFormArray() ?? ['voice' => '', 'audience' => '', 'do_dont' => ''],
            'channels' => $channels->map(function (Channel $c): array {
                $limits = $this->validator->limitsFor($c);

                return [
                    'id' => $c->id,
                    'platform' => $c->provider->value,
                    'name' => $c->name,
                    'max_characters' => $limits->maxCharacters,
                    'needs_media' => $limits->requiresMedia,
                ];
            })->values()->all(),
            'examples' => $channels
                ->filter(fn (Channel $c) => $only === null || $c->id === $only)
                ->flatMap(fn (Channel $c) => $this->examples->forChannel($c, $only === null ? 3 : BrandExamples::PER_CHANNEL)
                    ->map(fn ($e) => [
                        'channel_id' => $c->id,
                        'text' => $e->content_snapshot,
                        'engagement_rate' => $e->engagement_rate === null ? null : round($e->engagement_rate, 4),
                    ]))
                ->values()
                ->all(),
        ];
    }
}
