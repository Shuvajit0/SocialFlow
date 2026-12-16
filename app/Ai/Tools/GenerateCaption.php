<?php

namespace App\Ai\Tools;

use App\Models\AgentRun;
use App\Models\BrandProfile;
use App\Models\Channel;
use App\Services\Agent\Exceptions\ToolRefused;
use App\Services\Ai\ComposerAssistant;
use App\Services\Ai\Data\AiRequest;
use App\Services\Ai\Data\ChannelTarget;
use App\Services\Posts\PostValidator;
use Illuminate\Contracts\JsonSchema\JsonSchema;

/**
 * Caption ideas for one channel from a brief, with the brand voice; every
 * suggestion fits the platform's limit (TextFitter). Tokens count towards
 * the run's budget; no separate credit reservation.
 */
class GenerateCaption extends AgentTool
{
    public function __construct(protected ComposerAssistant $assistant, protected PostValidator $validator) {}

    public function name(): string
    {
        return 'generate_caption';
    }

    public function description(): string
    {
        return 'Write caption options for one channel from a short brief, in the brand voice and within the platform\'s character limit. Returns suggestions; nothing is saved.';
    }

    public function schema(JsonSchema $schema): array
    {
        return [
            'brief' => $schema->string()->max(1000)->required(),
            'channel_id' => $schema->integer()->required(),
        ];
    }

    public function execute(array $input, AgentRun $run): array
    {
        $brief = $this->string($input, 'brief', 1000);

        if ($brief === '') {
            throw new ToolRefused('brief is required.');
        }

        $channel = Channel::query()->find($this->int($input, 'channel_id', 0)) ?? throw new ToolRefused('Unknown channel id.');

        [$output, $result] = $this->assistant->generate(new AiRequest(
            action: AiRequest::CAPTION,
            brief: $brief,
            channels: [ChannelTarget::from($channel, $this->validator->limitsFor($channel))],
            brand: BrandProfile::query()->first()?->toFormArray(),
        ));

        $this->box?->addUsage($result->inputTokens, $result->outputTokens);

        return [
            'channel_id' => $channel->id,
            'suggestions' => $output['suggestions'],
        ];
    }
}
