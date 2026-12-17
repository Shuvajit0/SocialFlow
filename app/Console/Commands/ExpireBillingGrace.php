<?php

namespace App\Console\Commands;

use App\Services\Billing\BillingSync;
use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;

/**
 * Workspaces whose payment failed and whose grace period (config/billing.php
 * `grace_days`) has ended move to the free plan; the billing owner is told.
 * Idempotent: a workspace already on free is not touched again.
 */
#[Signature('billing:expire-grace')]
#[Description('Move workspaces whose payment grace period ended to the free plan')]
class ExpireBillingGrace extends Command
{
    public function handle(BillingSync $sync): int
    {
        $count = $sync->expireGracePeriods();

        $this->info("{$count} workspace(s) moved to the free plan.");

        return self::SUCCESS;
    }
}
