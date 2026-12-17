<?php

namespace App\Console\Commands;

use App\Models\Channel;
use App\Models\Workspace;
use App\Services\Agent\BrandExamples;
use App\Services\Plans\PlanLimits;
use App\Support\CurrentWorkspace;
use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;

/**
 * Weekly, after the metrics sync: each channel's best posts by engagement
 * rate become its auto brand examples (docs/PLAN.md, "Brand examples").
 */
#[Signature('brand-examples:refresh')]
#[Description('Refresh every channel\'s brand examples from engagement rate')]
class RefreshBrandExamples extends Command
{
    public function handle(BrandExamples $examples, CurrentWorkspace $current, PlanLimits $limits): int
    {
        $count = 0;
        $locked = [];

        Channel::acrossWorkspaces()->orderBy('id')->each(function (Channel $channel) use ($examples, $current, $limits, &$locked, &$count): void {
            // Locked by the plan: its current examples stay as they are.
            $locked[$channel->workspace_id] ??= ($workspace = Workspace::find($channel->workspace_id)) === null
                ? [] : $limits->lockedChannelIds($workspace);

            if (in_array((int) $channel->id, $locked[$channel->workspace_id], true)) {
                return;
            }

            $current->runAs($channel->workspace_id, fn () => $examples->refresh($channel));
            $count++;
        });

        $this->info("Refreshed brand examples of {$count} channel(s).");

        return self::SUCCESS;
    }
}
