<?php

namespace App\Console\Commands;

use App\Models\AgentStep;
use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;

/**
 * Retention (docs/PLAN.md, Agent mode privacy): the input / output of agent
 * steps older than config('agent.prune_days') are cleared. The step rows
 * (tool, status, time) and the run summary stay.
 */
#[Signature('agent:prune')]
#[Description('Clear the input and output of old agent steps')]
class PruneAgentSteps extends Command
{
    public function handle(): int
    {
        $days = max(1, (int) config('agent.prune_days', 90));

        $cleared = AgentStep::acrossWorkspaces()
            ->where('created_at', '<', now()->subDays($days))
            ->where(fn ($q) => $q->whereNotNull('input')->orWhereNotNull('output'))
            ->update(['input' => null, 'output' => null]);

        $this->info("Cleared {$cleared} agent step(s) older than {$days} days.");

        return self::SUCCESS;
    }
}
