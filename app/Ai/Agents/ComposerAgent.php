<?php

namespace App\Ai\Agents;

use App\Services\Ai\Data\AiPrompt;
use Illuminate\Contracts\JsonSchema\JsonSchema;
use Laravel\Ai\Contracts\Agent;
use Laravel\Ai\Contracts\HasStructuredOutput;
use Laravel\Ai\Promptable;
use Stringable;

/**
 * The composer helper's model call (laravel/ai). Instructions and the answer
 * shape come from App\Services\Ai\PromptBuilder; the answer is JSON:
 * {"suggestions": [string]} or {"variants": [{"channel_id", "text"}]}.
 */
class ComposerAgent implements Agent, HasStructuredOutput
{
    use Promptable;

    public function __construct(
        protected string $systemInstructions = '',
        protected string $shape = AiPrompt::SHAPE_SUGGESTIONS,
        protected int $outputTokens = 600,
    ) {}

    public static function for(AiPrompt $prompt): self
    {
        return new self($prompt->instructions, $prompt->shape, $prompt->maxOutputTokens);
    }

    public function instructions(): Stringable|string
    {
        return $this->systemInstructions;
    }

    /**
     * Read by laravel/ai (TextGenerationOptions) like the #[MaxTokens] attribute.
     */
    public function maxTokens(): int
    {
        return $this->outputTokens;
    }

    public function schema(JsonSchema $schema): array
    {
        if ($this->shape === AiPrompt::SHAPE_VARIANTS) {
            return [
                'variants' => $schema->array()->items($schema->object([
                    'channel_id' => $schema->integer()->required(),
                    'text' => $schema->string()->required(),
                ]))->required(),
            ];
        }

        return [
            'suggestions' => $schema->array()->items($schema->string())->required(),
        ];
    }
}
