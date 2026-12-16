<?php

namespace App\Services\Ai\Data;

/**
 * What is sent to the model: system instructions, the user prompt, the answer
 * shape and its token cap. Never logged or stored.
 */
final readonly class AiPrompt
{
    public const SHAPE_SUGGESTIONS = 'suggestions';

    public const SHAPE_VARIANTS = 'variants';

    public function __construct(
        public string $instructions,
        public string $prompt,
        public string $shape,
        public int $maxOutputTokens,
        public AiRequest $request,
    ) {}
}
