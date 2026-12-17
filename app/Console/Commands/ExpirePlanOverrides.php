<?php

namespace App\Console\Commands;

use App\Services\Billing\BillingSync;
use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;

/**
 * Super-admin plan overrides past their end date go back to the real plan
 * (subscription, trial, the hand-set plan, or free).
 */
#[Signature('admin:expire-plan-overrides')]
#[Description('End super-admin plan overrides whose end date has passed')]
class ExpirePlanOverrides extends Command
{
    public function handle(BillingSync $billing): int
    {
        $count = $billing->expireOverrides();
        $this->info("Ended {$count} plan override(s).");

        return self::SUCCESS;
    }
}
