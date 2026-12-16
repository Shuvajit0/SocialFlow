<?php

namespace App\Services\Agent\Drivers;

use App\Ai\Agents\ContentAgent;
use App\Models\AgentRun;
use App\Services\Agent\AgentLimits;
use App\Services\Agent\AgentPromptBuilder;
use App\Services\Agent\ToolBox;
use Closure;
use Laravel\Ai\Gateway\StepResponse;
use Laravel\Ai\Gateway\StepResult;
use Laravel\Ai\PendingStep;

/**
 * AGENT_DRIVER=sdk: the real model through laravel/ai with tool calling.
 * Provider / model as for the composer (config/assistant.php). Before each
 * model step the ToolBox guard runs (kill switches, budget, credits); a
 * stop ends the loop. Exceptions bubble up to AgentRunner.
 */
class SdkAgentDriver implements AgentDriver
{
    public function __construct(protected AgentPromptBuilder $prompts) {}

    public function run(AgentRun $run, ToolBox $box): void
    {
        $guard = function (PendingStep $step, Closure $next) use ($box): StepResult {
            if (! $box->stopped() && ($stop = $box->guard()) !== null) {
                $box->stop($stop->reason, $stop->detail);
            }

            if ($box->stopped()) {
                return StepResult::stop();
            }

            return $next($step)->then(fn (StepResponse $response) => $box->addUsage(
                $response->usage->inputTokens,
                $response->usage->outputTokens,
            ));
        };

        $agent = new ContentAgent(
            $this->prompts->instructions($run, $box->names()),
            $box->tools(),
            // Model steps: every tool call is one more step, plus the answer.
            AgentLimits::maxSteps() + 1,
            (int) config('agent.max_output_tokens', 1500),
            [$guard],
        );

        $agent->prompt(
            $this->prompts->prompt($run),
            provider: config('assistant.provider') ?: null,
            model: config('assistant.model') ?: null,
            timeout: (int) config('assistant.timeout', 30) * 2,
        );
    }
}
