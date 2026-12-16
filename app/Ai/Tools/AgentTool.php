<?php

namespace App\Ai\Tools;

use App\Models\AgentRun;
use App\Services\Agent\Exceptions\ToolRefused;
use App\Services\Agent\ToolBox;
use Laravel\Ai\Contracts\Tool;
use Laravel\Ai\Tools\Request;
use LogicException;
use Stringable;

/**
 * Base of the agent's tools (docs/PLAN.md, "Agent-er tools"). Each tool is a
 * laravel/ai Tool, but the model never runs execute() directly: handle()
 * goes through the run's ToolBox, which checks the kill switches, step and
 * token limits and writes the agent_steps log first.
 *
 * execute() runs with the run's workspace as CurrentWorkspace, so every
 * Eloquent query is workspace-scoped. It returns plain data for the model,
 * or throws ToolRefused with a short reason.
 */
abstract class AgentTool implements Tool
{
    protected ?ToolBox $box = null;

    abstract public function name(): string;

    /**
     * @param  array<string, mixed>  $input
     * @return array<string, mixed>
     *
     * @throws ToolRefused
     */
    abstract public function execute(array $input, AgentRun $run): array;

    public function bindTo(ToolBox $box): static
    {
        $this->box = $box;

        return $this;
    }

    public function handle(Request $request): Stringable|string
    {
        if ($this->box === null) {
            throw new LogicException('Agent tools only run through a ToolBox.');
        }

        return $this->box->callForModel($this->name(), $request->all());
    }

    /**
     * @param  array<string, mixed>  $input
     */
    protected function int(array $input, string $key, ?int $default = null): ?int
    {
        $value = $input[$key] ?? null;

        return is_numeric($value) ? (int) $value : $default;
    }

    /**
     * @param  array<string, mixed>  $input
     */
    protected function string(array $input, string $key, int $max): string
    {
        $value = $input[$key] ?? '';

        return is_string($value) ? mb_substr(trim($value), 0, $max) : '';
    }
}
