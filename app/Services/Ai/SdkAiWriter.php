<?php

namespace App\Services\Ai;

use App\Ai\Agents\ComposerAgent;
use App\Services\Ai\Data\AiPrompt;
use App\Services\Ai\Data\AiResult;
use Laravel\Ai\Responses\StructuredAgentResponse;
use UnexpectedValueException;

/**
 * AI_DRIVER=sdk: the real model through laravel/ai. The provider is
 * config('assistant.provider') (AI_PROVIDER, else config/ai.php's default),
 * the model config('assistant.model') (else the provider's default).
 * Exceptions bubble up; ComposerAssistant refunds and never logs the body.
 */
class SdkAiWriter implements AiWriter
{
    public function write(AiPrompt $prompt): AiResult
    {
        $response = ComposerAgent::for($prompt)->prompt(
            $prompt->prompt,
            provider: config('assistant.provider') ?: null,
            model: config('assistant.model') ?: null,
            timeout: (int) config('assistant.timeout', 30),
        );

        if (! $response instanceof StructuredAgentResponse) {
            throw new UnexpectedValueException('Expected a structured AI answer.');
        }

        $data = $response->toArray();
        $variants = [];

        foreach ((array) ($data['variants'] ?? []) as $variant) {
            if (is_array($variant) && isset($variant['channel_id'], $variant['text']) && is_string($variant['text'])) {
                $variants[(int) $variant['channel_id']] = $variant['text'];
            }
        }

        return new AiResult(
            suggestions: array_values(array_filter((array) ($data['suggestions'] ?? []), 'is_string')),
            variants: $variants,
            inputTokens: $response->usage->inputTokens,
            outputTokens: $response->usage->outputTokens,
            provider: $response->meta->provider,
            model: $response->meta->model,
        );
    }
}
