<?php

namespace App\Console\Commands;

use App\Models\Channel;
use App\Services\Agent\BrandExamples;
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
    public function handle(BrandExamples $examples, CurrentWorkspace $current): int
    {
        $count = 0;

        Channel::acrossWorkspaces()->orderBy('id')->each(function (Channel $channel) use ($examples, $current, &$count): void {
            $current->runAs($channel->workspace_id, fn () => $examples->refresh($channel));
            $count++;
        });

        $this->info("Refreshed brand examples of {$count} channel(s).");

        return self::SUCCESS;
    }
}
