<?php

namespace App\Console\Commands;

use App\Models\Workspace;
use App\Services\Ai\AiCredits;
use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;

/**
 * Creates this month's AI credit balance for every workspace. Idempotent:
 * balances are also created on first use, and a second run adds nothing.
 */
#[Signature('ai:credits:rollover')]
#[Description("Create this month's AI credit balances (idempotent)")]
class RolloverAiCredits extends Command
{
    public function handle(AiCredits $credits): int
    {
        $count = 0;

        Workspace::query()->orderBy('id')->each(function (Workspace $workspace) use ($credits, &$count): void {
            $credits->balanceFor($workspace);
            $count++;
        });

        $this->info("AI credit balances ready for {$count} workspace(s) (period {$credits->periodStart()->toDateString()}).");

        return self::SUCCESS;
    }
}
