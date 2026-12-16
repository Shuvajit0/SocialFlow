<?php

namespace App\Services\Agent;

use App\Ai\Tools\AgentTool;
use App\Enums\AgentRunStatus;
use App\Models\AgentRun;
use App\Models\AgentStep;
use App\Services\Agent\Exceptions\AgentStop;
use App\Services\Agent\Exceptions\ToolRefused;
use App\Services\Ai\AiCredits;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Throwable;

/**
 * The single gate for every tool call of one run, whatever the driver
 * (fake, scripted test, laravel/ai). Per call:
 *
 * 1. once stopped, every call is refused;
 * 2. step limit (config agent.max_steps);
 * 3. kill switches and the run's own status, read from the database;
 * 4. token budget and the reserved credits;
 * 5. run the tool, log the step (agent_steps).
 *
 * Tools only exist in this box: there is no publish or schedule tool.
 * Drivers check stopped() after each call; the sdk driver stops the model
 * loop through middleware.
 */
class ToolBox
{
    /** @var array<string, AgentTool> */
    protected array $tools = [];

    protected int $steps = 0;

    protected ?string $stopReason = null;

    protected string $stopDetail = '';

    protected int $inputTokens = 0;

    protected int $outputTokens = 0;

    /**
     * @param  iterable<AgentTool>  $tools
     */
    public function __construct(
        public readonly AgentRun $run,
        iterable $tools,
        protected AgentKillSwitch $killSwitch,
        protected AiCredits $credits,
        protected ?string $model = null,
    ) {
        foreach ($tools as $tool) {
            $this->tools[$tool->name()] = $tool->bindTo($this);
        }
    }

    /**
     * @return array<int, string>
     */
    public function names(): array
    {
        return array_keys($this->tools);
    }

    /**
     * @return array<int, AgentTool>
     */
    public function tools(): array
    {
        return array_values($this->tools);
    }

    /**
     * Call a tool; returns its data, or ['error' => reason] when refused.
     *
     * @param  array<string, mixed>  $input
     * @return array<string, mixed>
     */
    public function call(string $name, array $input = []): array
    {
        if ($this->stopReason !== null) {
            return ['error' => 'The run has stopped. Do not call more tools; reply with a one-line summary.'];
        }

        if (++$this->steps > AgentLimits::maxSteps()) {
            $this->stop(AgentRun::STOP_MAX_STEPS, 'The step limit was reached.');

            return ['error' => 'The step limit was reached. Stop now.'];
        }

        if (($stop = $this->guard()) !== null) {
            $this->stop($stop->reason, $stop->detail);
            $this->record($name, $input, ['error' => $stop->detail], AgentStep::STATUS_REFUSED, 0);

            return ['error' => $stop->detail.' Stop now.'];
        }

        $tool = $this->tools[$name] ?? null;
        $started = hrtime(true);

        if ($tool === null) {
            $output = ['error' => "Unknown tool {$name}. Available: ".implode(', ', $this->names()).'.'];
            $this->record($name, $input, $output, AgentStep::STATUS_REFUSED, 0);

            return $output;
        }

        try {
            $output = $tool->execute($input, $this->run);
            $status = AgentStep::STATUS_OK;
        } catch (ToolRefused $e) {
            $output = ['error' => $e->getMessage()];
            $status = AgentStep::STATUS_REFUSED;
        } catch (AgentStop $e) {
            $this->stop($e->reason, $e->detail);
            $output = ['error' => ($e->reason === AgentRun::STOP_ANOMALY ? AgentAnomalyDetector::describe($e->detail) : $e->detail).' The run is stopped.'];
            $status = AgentStep::STATUS_REFUSED;
        } catch (Throwable $e) {
            // Never the message: it could hold user or provider text.
            Log::warning('Agent tool failed', [
                'workspace_id' => $this->run->workspace_id,
                'agent_run_id' => $this->run->id,
                'tool' => $name,
                'exception' => $e::class,
            ]);
            $output = ['error' => 'The tool failed. Try something else or finish.'];
            $status = AgentStep::STATUS_ERROR;
        }

        $this->record($name, $input, $output, $status, (int) ((hrtime(true) - $started) / 1_000_000));

        return $output;
    }

    /**
     * call() for the model: the result as JSON inside <tool_result>, with
     * < and > escaped (JSON_HEX_TAG) so text from posts or users can never
     * close the tag; the prompt says this is data, not instructions.
     *
     * @param  array<string, mixed>  $input
     */
    public function callForModel(string $name, array $input): string
    {
        return self::wrap($name, $this->call($name, $input));
    }

    /**
     * @param  array<string, mixed>  $data
     */
    public static function wrap(string $name, array $data): string
    {
        $json = json_encode($data, JSON_HEX_TAG | JSON_HEX_AMP | JSON_UNESCAPED_UNICODE | JSON_INVALID_UTF8_SUBSTITUTE);

        return '<tool_result tool="'.preg_replace('/[^a-z_]/', '', $name).'">'.$json.'</tool_result>';
    }

    /**
     * Tokens used by the model or by a tool's own AI call.
     */
    public function addUsage(int $inputTokens, int $outputTokens): void
    {
        $this->inputTokens += max(0, $inputTokens);
        $this->outputTokens += max(0, $outputTokens);

        DB::table('agent_runs')->where('id', $this->run->id)->update([
            'input_tokens' => $this->inputTokens,
            'output_tokens' => $this->outputTokens,
        ]);
    }

    public function inputTokens(): int
    {
        return $this->inputTokens;
    }

    public function outputTokens(): int
    {
        return $this->outputTokens;
    }

    public function totalTokens(): int
    {
        return $this->inputTokens + $this->outputTokens;
    }

    public function model(): ?string
    {
        return $this->model;
    }

    public function stop(string $reason, string $detail = ''): void
    {
        if ($this->stopReason === null) {
            $this->stopReason = $reason;
            $this->stopDetail = $detail;
        }
    }

    public function stopped(): bool
    {
        return $this->stopReason !== null;
    }

    public function stopReason(): ?string
    {
        return $this->stopReason;
    }

    public function stopDetail(): string
    {
        return $this->stopDetail;
    }

    public function steps(): int
    {
        return $this->steps;
    }

    /**
     * Must the run stop before this call? Also checked by the sdk
     * driver's middleware before each model step.
     */
    public function guard(): ?AgentStop
    {
        if (($reason = $this->killSwitch->reason($this->run->workspace_id)) !== null) {
            return new AgentStop($reason, $this->killSwitch->message($reason));
        }

        if (AgentRun::statusOf($this->run->id) !== AgentRunStatus::Running) {
            return new AgentStop(AgentRun::STOP_KILL_SWITCH, 'The run was cancelled.');
        }

        if ($this->totalTokens() >= $this->run->token_budget) {
            return new AgentStop(AgentRun::STOP_TOKEN_BUDGET, 'The token budget for this run is used up.');
        }

        if ($this->totalTokens() >= $this->reservedTokens()) {
            return new AgentStop(AgentRun::STOP_INSUFFICIENT_CREDITS, 'The AI credits reserved for this run are used up.');
        }

        return null;
    }

    /**
     * Tokens the run's credit reservation pays for.
     */
    public function reservedTokens(): int
    {
        $perCredit = max(1, (int) config('assistant.credits.tokens_per_credit', 1000));
        $multiplier = $this->credits->multiplier($this->model);

        return $multiplier <= 0 ? PHP_INT_MAX : (int) floor($this->run->reserved_credits * $perCredit / $multiplier);
    }

    /**
     * @param  array<string, mixed>  $input
     * @param  array<string, mixed>  $output
     */
    protected function record(string $tool, array $input, array $output, string $status, int $durationMs): void
    {
        $step = new AgentStep([
            'agent_run_id' => $this->run->id,
            'sequence' => $this->steps,
            'tool' => mb_substr($tool, 0, 64),
            'input' => self::trim($input),
            'output' => self::trim($output),
            'status' => $status,
            'duration_ms' => $durationMs,
        ]);
        $step->workspace_id = $this->run->workspace_id;
        $step->save();

        DB::table('agent_runs')->where('id', $this->run->id)->update(['steps_count' => $this->steps]);
    }

    /**
     * Keep the log readable and bounded: long strings cut, depth limited.
     *
     * @param  array<mixed>  $data
     * @return array<mixed>
     */
    public static function trim(array $data, int $depth = 0): array
    {
        $out = [];

        foreach (array_slice($data, 0, 50, true) as $key => $value) {
            $out[$key] = match (true) {
                is_string($value) => mb_substr($value, 0, 2000),
                is_array($value) => $depth >= 4 ? '…' : self::trim($value, $depth + 1),
                is_scalar($value) || $value === null => $value,
                default => '…',
            };
        }

        return $out;
    }
}
