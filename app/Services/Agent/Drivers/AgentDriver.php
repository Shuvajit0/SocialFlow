<?php

namespace App\Services\Agent\Drivers;

use App\Models\AgentRun;
use App\Services\Agent\ToolBox;

/**
 * Runs the agent's loop for one run. Every tool call goes through the
 * ToolBox; the driver reports model token usage with $box->addUsage() and
 * stops as soon as $box->stopped().
 */
interface AgentDriver
{
    public function run(AgentRun $run, ToolBox $box): void;
}
