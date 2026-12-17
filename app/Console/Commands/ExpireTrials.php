<?php

namespace App\Console\Commands;

use App\Services\Billing\BillingSync;
use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;

/**
 * Card-free trials: reminds the billing owner a few days before the end
 * (once), then moves workspaces without a subscription to the free plan.
 */
#[Signature('billing:expire-trials')]
#[Description('Remind about ending trials and move ended trials to the free plan')]
class ExpireTrials extends Command
{
    public function handle(BillingSync $sync): int
    {
        $count = $sync->expireTrials();

        $this->info("{$count} trial workspace(s) moved to the free plan.");

        return self::SUCCESS;
    }
}
