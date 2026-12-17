<?php

namespace App\Services\Agent;

use App\Ai\Tools\CreateDraftPost;
use App\Ai\Tools\GenerateCaption;
use App\Ai\Tools\GetAnalytics;
use App\Ai\Tools\GetBestTimes;
use App\Ai\Tools\GetBrandProfile;
use App\Ai\Tools\ListScheduledPosts;
use App\Ai\Tools\RequestApproval;
use App\Enums\AgentRunStatus;
use App\Models\AgentRun;
use App\Models\AiCreditLedgerEntry;
use App\Models\Workspace;
use App\Notifications\AgentPausedNotification;
use App\Services\Agent\Drivers\AgentDriverManager;
use App\Services\Agent\Exceptions\AgentStop;
use App\Services\Ai\AiCredits;
use App\Services\Notifications\Recipients;
use App\Support\CurrentWorkspace;
use Carbon\CarbonImmutable;
use Illuminate\Contracts\Container\Container;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Notification;
use Throwable;

/**
 * Executes one queued run (App\Jobs\RunAgent): kill-switch check, the
 * driver loop through a ToolBox, then the end of the run: final status,
 * credits charged for the tokens used (the rest of the reservation goes
 * back), drafts not yet announced are announced, admins alerted on an
 * anomaly. Logs only ids and exception classes.
 */
class AgentRunner
{
    /** The agent's tools; nothing here can publish or schedule. */
    public const TOOLS = [
        GetBrandProfile::class,
        GetAnalytics::class,
        GetBestTimes::class,
        ListScheduledPosts::class,
        GenerateCaption::class,
        CreateDraftPost::class,
        RequestApproval::class,
    ];

    public function __construct(
        protected Container $container,
        protected CurrentWorkspace $current,
        protected AgentKillSwitch $killSwitch,
        protected AgentDriverManager $drivers,
        protected AiCredits $credits,
        protected AgentApprovalRequests $approvals,
        protected Recipients $recipients,
    ) {}

    public function run(int $runId): void
    {
        $run = AgentRun::acrossWorkspaces()->find($runId);

        if ($run === null) {
            return;
        }

        $this->current->runAs($run->workspace_id, function () use ($run): void {
            if ($run->status !== AgentRunStatus::Queued) {
                // Redelivered while running: leave it alone. Cancelled before
                // it started: give the reservation back.
                if (! $run->isActive()) {
                    $this->settleCredits($run, 0, 0);
                }

                return;
            }

            if (($reason = $this->killSwitch->reason($run->workspace_id)) !== null) {
                $this->finish($run, null, $reason);

                return;
            }

            $run->forceFill(['status' => AgentRunStatus::Running, 'started_at' => CarbonImmutable::now()])->save();

            $box = $this->toolBox($run);

            try {
                $this->drivers->driver()->run($run, $box);
            } catch (AgentStop $e) {
                $box->stop($e->reason, $e->detail);
            } catch (Throwable $e) {
                Log::warning('Agent run failed', [
                    'workspace_id' => $run->workspace_id,
                    'agent_run_id' => $run->id,
                    'user_id' => $run->user_id,
                    'exception' => $e::class,
                ]);
                $box->stop(AgentRun::STOP_ERROR, class_basename($e));
            }

            $this->finish($run, $box, $box->stopReason());
        });
    }

    public function toolBox(AgentRun $run): ToolBox
    {
        return new ToolBox(
            $run,
            array_map(fn (string $class) => $this->container->make($class), self::TOOLS),
            $this->killSwitch,
            $this->credits,
            $this->drivers->model(),
        );
    }

    public static function statusFor(?string $reason): AgentRunStatus
    {
        return match ($reason) {
            null, AgentRun::STOP_MAX_STEPS, AgentRun::STOP_TOKEN_BUDGET => AgentRunStatus::Completed,
            AgentRun::STOP_ANOMALY => AgentRunStatus::Paused,
            AgentRun::STOP_KILL_SWITCH, AgentRun::STOP_GLOBAL_DISABLE, AgentRun::STOP_SUSPENDED => AgentRunStatus::Cancelled,
            default => AgentRunStatus::Failed,
        };
    }

    protected function finish(AgentRun $run, ?ToolBox $box, ?string $reason): void
    {
        $in = $box?->inputTokens() ?? 0;
        $out = $box?->outputTokens() ?? 0;
        $credits = $this->settleCredits($run, $in, $out);

        // Paused workspace while running: the kill switch already marked it cancelled.
        $status = AgentRun::statusOf($run->id) === AgentRunStatus::Cancelled ? AgentRunStatus::Cancelled : self::statusFor($reason);

        $plan = [];

        if ($reason === AgentRun::STOP_ANOMALY && $box !== null) {
            $plan['anomaly'] = $box->stopDetail();
        }

        $run->refresh();
        $run->mergePlan($plan)->forceFill([
            'status' => $status,
            'stop_reason' => $status === AgentRunStatus::Cancelled ? ($run->stop_reason ?? $reason ?? AgentRun::STOP_KILL_SWITCH) : $reason,
            'input_tokens' => $in,
            'output_tokens' => $out,
            'credits_used' => $credits,
            'steps_count' => $box?->steps() ?? 0,
            'finished_at' => CarbonImmutable::now(),
        ])->save();

        // Drafts stay pending_approval even when the run stopped: tell the approvers.
        $this->approvals->announce($run);

        if ($status === AgentRunStatus::Paused) {
            $workspace = Workspace::query()->find($run->workspace_id);

            if ($workspace !== null) {
                Notification::send(
                    $this->recipients->admins($workspace->id),
                    new AgentPausedNotification($workspace->id, $workspace->name, $run->id, AgentAnomalyDetector::describe((string) ($plan['anomaly'] ?? ''))),
                );
            }
        }
    }

    /**
     * Charge the tokens used (the reservation is released either way), or
     * refund when nothing was used. Returns the credits charged.
     */
    protected function settleCredits(AgentRun $run, int $inputTokens, int $outputTokens): int
    {
        $entry = AiCreditLedgerEntry::query()
            ->where('agent_run_id', $run->id)
            ->where('status', AiCreditLedgerEntry::STATUS_RESERVED)
            ->first();

        if ($entry === null) {
            return (int) AiCreditLedgerEntry::query()->where('agent_run_id', $run->id)->sum('credits');
        }

        if ($inputTokens + $outputTokens === 0) {
            $this->credits->refund($entry, 'agent run used nothing');

            return 0;
        }

        $model = $this->drivers->model();
        $provider = config('agent.driver') === 'sdk' ? (config('assistant.provider') ?: config('ai.default')) : 'fake';

        return $this->credits->charge($entry, $inputTokens, $outputTokens, is_string($provider) ? $provider : null, $model)->credits;
    }
}
