<?php

namespace App\Ai\Agents;

use App\Ai\Tools\AgentTool;
use Laravel\Ai\Contracts\Agent;
use Laravel\Ai\Contracts\HasMiddleware;
use Laravel\Ai\Contracts\HasTools;
use Laravel\Ai\Promptable;
use Stringable;

/**
 * Agent mode's model loop (laravel/ai, tool calling). The tools are the
 * run's ToolBox tools only; the middleware stops the loop once the ToolBox
 * has stopped and records each step's token usage.
 */
class ContentAgent implements Agent, HasMiddleware, HasTools
{
    use Promptable;

    /**
     * @param  array<int, AgentTool>  $agentTools
     * @param  array<int, mixed>  $stepMiddleware
     */
    public function __construct(
        protected string $systemInstructions,
        protected array $agentTools,
        protected int $steps,
        protected int $outputTokens,
        protected array $stepMiddleware = [],
    ) {}

    public function instructions(): Stringable|string
    {
        return $this->systemInstructions;
    }

    public function tools(): iterable
    {
        return $this->agentTools;
    }

    public function middleware(): array
    {
        return $this->stepMiddleware;
    }

    /**
     * Read by laravel/ai (TextGenerationOptions) like #[MaxSteps].
     */
    public function maxSteps(): int
    {
        return $this->steps;
    }

    public function maxTokens(): int
    {
        return $this->outputTokens;
    }
}
