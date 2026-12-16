<?php

namespace Tests\Support;

use App\Services\Ai\AiWriter;
use App\Services\Ai\Data\AiPrompt;
use App\Services\Ai\Data\AiResult;
use App\Services\Ai\FakeAiWriter;
use Closure;

/**
 * Test writer: records every prompt, then answers with $answer (or the fake
 * writer's answer). $during runs while the "model call" is in flight, to
 * interleave a second request with the first.
 */
class RecordingAiWriter implements AiWriter
{
    /** @var array<int, AiPrompt> */
    public array $prompts = [];

    /**
     * @param  (Closure(AiPrompt): AiResult)|null  $answer
     * @param  (Closure(AiPrompt): void)|null  $during
     */
    public function __construct(
        public ?Closure $answer = null,
        public ?Closure $during = null,
    ) {}

    public function write(AiPrompt $prompt): AiResult
    {
        $this->prompts[] = $prompt;

        if ($this->during !== null) {
            $during = $this->during;
            $this->during = null;
            $during($prompt);
        }

        return $this->answer !== null ? ($this->answer)($prompt) : (new FakeAiWriter)->write($prompt);
    }

    public function lastPrompt(): ?AiPrompt
    {
        return $this->prompts[array_key_last($this->prompts) ?? 0] ?? null;
    }
}
