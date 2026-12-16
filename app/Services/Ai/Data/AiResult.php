<?php

namespace App\Services\Ai\Data;

/**
 * The model's answer and its real token usage (charged as credits).
 */
final readonly class AiResult
{
    /**
     * @param  array<int, string>  $suggestions
     * @param  array<int, string>  $variants  channel id => text
     */
    public function __construct(
        public array $suggestions = [],
        public array $variants = [],
        public int $inputTokens = 0,
        public int $outputTokens = 0,
        public ?string $provider = null,
        public ?string $model = null,
    ) {}
}
