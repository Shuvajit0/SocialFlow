<?php

namespace App\Services\Agent;

use App\Enums\AgentRunStatus;
use App\Jobs\RunAgent;
use App\Models\AgentRun;
use App\Models\AiCreditLedgerEntry;
use App\Models\User;
use App\Models\Workspace;
use App\Services\Agent\Drivers\AgentDriverManager;
use App\Services\Agent\Exceptions\AgentUnavailable;
use App\Services\Ai\AiCredits;
use App\Services\Ai\Exceptions\InsufficientAiCredits;
use App\Services\Plans\PlanLimits;
use Illuminate\Support\Facades\DB;

/**
 * Starts agent runs: plan and kill-switch checks, credits reserved up
 * front for the whole run, then the queued job. The model is never called
 * in the HTTP request.
 */
class AgentRuns
{
    /** A run needs at least this many tokens' worth of credits to start. */
    public const MIN_TOKENS = 4000;

    public function __construct(
        protected PlanLimits $limits,
        protected AgentKillSwitch $killSwitch,
        protected AiCredits $credits,
        protected AgentDriverManager $drivers,
    ) {}

    /**
     * @throws AgentUnavailable|InsufficientAiCredits
     */
    public function start(Workspace $workspace, User $user, string $goal, int $requestedPosts): AgentRun
    {
        $this->assertAvailable($workspace);

        $budget = $this->limits->agentTokenBudget($workspace);
        $model = $this->drivers->model();
        $wanted = $this->credits->creditsFor($budget, $model);
        $minimum = $this->credits->creditsFor(min($budget, self::MIN_TOKENS), $model);
        $remaining = $this->credits->remaining($this->credits->balanceFor($workspace));

        if ($remaining < $minimum) {
            throw new InsufficientAiCredits($minimum, $remaining);
        }

        $run = DB::transaction(function () use ($workspace, $user, $goal, $requestedPosts, $budget, $wanted, $remaining): AgentRun {
            $run = new AgentRun([
                'user_id' => $user->id,
                'goal' => $goal,
                'requested_posts' => $requestedPosts,
                'status' => AgentRunStatus::Queued,
                'token_budget' => $budget,
                'plan' => ['requested_posts' => $requestedPosts, 'announced' => []],
            ]);
            $run->workspace_id = $workspace->id;
            $run->save();

            // Reserve the plan's budget, or what is left of this month's credits.
            $entry = $this->credits->reserve($workspace, $user, 'agent_run', min($wanted, $remaining), AiCreditLedgerEntry::TYPE_TEXT, $run->id);

            $run->reserved_credits = $entry->reserved_credits;
            $run->save();

            return $run;
        });

        RunAgent::dispatch($run->id)->afterCommit();

        return $run;
    }

    /**
     * @throws AgentUnavailable
     */
    public function assertAvailable(Workspace $workspace): void
    {
        if (! $this->limits->agentEnabled($workspace)) {
            throw new AgentUnavailable($this->limits->agentMessage(), 403);
        }

        if (($reason = $this->killSwitch->reason($workspace)) !== null) {
            throw new AgentUnavailable($this->killSwitch->message($reason), 423);
        }
    }
}
