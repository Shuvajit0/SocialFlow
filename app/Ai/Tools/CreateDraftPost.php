<?php

namespace App\Ai\Tools;

use App\Models\AgentRun;
use App\Services\Agent\AgentPostCreator;
use App\Services\Agent\Exceptions\ToolRefused;
use Carbon\CarbonImmutable;
use Illuminate\Contracts\JsonSchema\JsonSchema;
use Throwable;

/**
 * A draft post on one or more channels. Always waits for approval
 * (pending_approval); limits and the anomaly guard are in AgentPostCreator.
 */
class CreateDraftPost extends AgentTool
{
    public function __construct(protected AgentPostCreator $creator) {}

    public function name(): string
    {
        return 'create_draft_post';
    }

    public function description(): string
    {
        return 'Save a draft post for people to review. It is never published or scheduled by you: a person approves it first. Optional per-channel override texts and a suggested time (ISO 8601, in the future).';
    }

    public function schema(JsonSchema $schema): array
    {
        return [
            'content' => $schema->string()->max(5000)->required(),
            'channel_ids' => $schema->array()->items($schema->integer())->min(1)->max(10)->required(),
            'overrides' => $schema->array()->items($schema->object([
                'channel_id' => $schema->integer()->required(),
                'text' => $schema->string()->max(5000)->required(),
            ])),
            'suggested_at' => $schema->string()->description('ISO 8601 date and time with offset'),
        ];
    }

    public function execute(array $input, AgentRun $run): array
    {
        $channelIds = array_values(array_filter((array) ($input['channel_ids'] ?? []), 'is_numeric'));

        $overrides = [];

        foreach ((array) ($input['overrides'] ?? []) as $override) {
            if (is_array($override) && isset($override['channel_id'], $override['text']) && is_numeric($override['channel_id'])) {
                $overrides[(int) $override['channel_id']] = (string) $override['text'];
            }
        }

        $post = $this->creator->create(
            $run,
            $this->string($input, 'content', 5000),
            array_map('intval', $channelIds),
            $overrides,
            $this->suggestedAt($input['suggested_at'] ?? null),
        );

        return [
            'post_id' => $post->id,
            'status' => $post->status->value,
            'suggested_at' => $post->scheduled_at?->toIso8601String(),
            'note' => 'Saved as a draft waiting for approval.',
        ];
    }

    protected function suggestedAt(mixed $value): ?CarbonImmutable
    {
        if (! is_string($value) || trim($value) === '') {
            return null;
        }

        try {
            return CarbonImmutable::parse($value);
        } catch (Throwable) {
            throw new ToolRefused('suggested_at is not a valid ISO 8601 time.');
        }
    }
}
