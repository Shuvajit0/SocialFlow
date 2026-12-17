<?php

namespace App\Services\Billing;

use App\Models\User;
use App\Models\Workspace;

/**
 * The card-free trial (config/billing.php `trial`): the trial plan for a few
 * days, no Stripe involved. A user gets it once, on the first workspace they
 * own (trial_used_at keeps it from coming back after that one is deleted).
 * When it ends, BillingSync moves the workspace to free unless it has a
 * subscription by then.
 */
class WorkspaceTrial
{
    public function startIfEligible(Workspace $workspace, User $owner): bool
    {
        $days = (int) config('billing.trial.days', 0);
        $plan = (string) config('billing.trial.plan', '');

        if ($days <= 0 || ! array_key_exists($plan, (array) config('plans.plans', []))) {
            return false;
        }

        // Only the first workspace a user owns (existing owners, from before
        // billing, don't get one for a new workspace either).
        if (Workspace::query()->where('owner_id', $owner->id)->whereKeyNot($workspace->id)->exists()) {
            return false;
        }

        // Claimed with a guarded UPDATE: two workspaces created at once can't
        // both get a trial.
        $claimed = User::query()
            ->whereKey($owner->id)
            ->whereNull('trial_used_at')
            ->update(['trial_used_at' => now()]);

        if ($claimed === 0) {
            return false;
        }

        $owner->trial_used_at = now();

        $workspace->forceFill([
            'plan' => $plan,
            'trial_ends_at' => now()->addDays($days),
        ])->save();

        return true;
    }
}
