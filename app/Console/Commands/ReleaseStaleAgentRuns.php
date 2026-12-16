<?php

namespace App\Console\Commands;

use App\Enums\AgentRunStatus;
use App\Models\AgentRun;
use App\Models\AiCreditLedgerEntry;
use App\Services\Ai\AiCredits;
use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;

/**
 * Runs whose worker died (still queued / running past the job timeout) are
 * marked failed and their credit reservation is refunded.
 */
#[Signature('agent:release-stale-runs')]
#[Description('Fail agent runs whose worker died and refund their credits')]
class ReleaseStaleAgentRuns extends Command
{
    public function handle(AiCredits $credits): int
    {
        $cutoff = now()->subMinutes((int) config('agent.max_run_minutes', 15) + 5);
        $released = 0;

        AgentRun::acrossWorkspaces()
            ->whereIn('status', array_map(fn (AgentRunStatus $s) => $s->value, AgentRunStatus::active()))
            ->where('created_at', '<', $cutoff)
            ->orderBy('id')
            ->each(function (AgentRun $run) use ($credits, &$released): void {
                $run->forceFill([
                    'status' => AgentRunStatus::Failed,
                    'stop_reason' => AgentRun::STOP_ERROR,
                    'finished_at' => now(),
                ])->save();

                AiCreditLedgerEntry::acrossWorkspaces()
                    ->where('agent_run_id', $run->id)
                    ->where('status', AiCreditLedgerEntry::STATUS_RESERVED)
                    ->get()
                    ->each(fn (AiCreditLedgerEntry $entry) => $credits->refund($entry, 'stale agent run'));

                $released++;
            });

        $this->info("Released {$released} stale agent run(s).");

        return self::SUCCESS;
    }
}
