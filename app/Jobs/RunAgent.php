<?php

namespace App\Jobs;

use App\Jobs\Concerns\RunsLong;
use App\Services\Agent\AgentRunner;
use Illuminate\Contracts\Queue\ShouldBeUnique;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;

/**
 * One agent run (docs/PLAN.md, "Agent mode"): long work stays on the queue,
 * never in an HTTP request. One try: a crashed run is not replayed (its
 * reservation is refunded by ai:release-stale-reservations).
 */
class RunAgent implements ShouldBeUnique, ShouldQueue
{
    use Queueable, RunsLong;

    public int $tries = 1;

    public function __construct(public int $runId)
    {
        $this->timeout = (int) config('agent.max_run_minutes', 15) * 60;
        $this->onQueue('agent');
        $this->onLongConnection();
    }

    public function uniqueId(): string
    {
        return (string) $this->runId;
    }

    public function handle(AgentRunner $runner): void
    {
        $runner->run($this->runId);
    }
}
