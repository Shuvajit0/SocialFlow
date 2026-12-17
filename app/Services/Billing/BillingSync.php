<?php

namespace App\Services\Billing;

use App\Models\Workspace;
use App\Notifications\BillingNotification;
use App\Services\Ai\AiCredits;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Laravel\Cashier\Subscription;
use Stripe\Subscription as StripeSubscription;

/**
 * The one place that decides workspaces.plan from billing state (docs/PLAN.md,
 * "Billing"). Every limit (seats, clients, AI credits, Agent mode, scheduled
 * reports) is read from the plan through PlanLimits, so setting the plan here
 * is all an upgrade or downgrade needs; the AI credit balance is refreshed at
 * once so a bigger allowance is usable right away.
 *
 * The plan, in order:
 *  1. The `default` subscription is valid (active, trialing, or cancelled but
 *     paid until its period ends) and no payment is outstanding: its price's
 *     plan. An unknown price never throws: the workspace gets free, the
 *     billing owner is told once and the price ID is logged.
 *  2. A payment failed (invoice.payment_failed or status past_due / unpaid):
 *     the paid plan stays until billing_grace_ends_at, then free. Only a paid
 *     invoice (or a new subscription) clears it.
 *  3. The card-free trial is running (trial_ends_at in the future): its plan.
 *  4. Otherwise free.
 *
 * Downgrades keep all data; PlanLimits only stops new work beyond the limits.
 *
 * Only billing events (webhooks, the grace / trial commands) call this, so a
 * workspace that never touched Stripe keeps a plan set by hand.
 */
class BillingSync
{
    public const FREE = 'free';

    public function __construct(protected BillingPlans $plans, protected AiCredits $credits) {}

    /**
     * Recompute and save the workspace's plan; returns it.
     */
    public function apply(Workspace $workspace): string
    {
        $notification = null;

        $plan = DB::transaction(function () use ($workspace, &$notification): string {
            $workspace = $this->lock($workspace);
            $old = $workspace->plan;
            $subscription = $this->subscription($workspace);

            if ($this->failedPaymentStatus($subscription)) {
                $this->beginGrace($workspace, $old);
            }

            [$plan, $unknownPrice] = $this->resolve($workspace, $subscription);

            if ($unknownPrice !== null) {
                Log::warning('billing.unknown_price', [
                    'workspace_id' => $workspace->id,
                    'price_id' => $unknownPrice,
                ]);

                if ($workspace->billing_unknown_price !== $unknownPrice) {
                    $workspace->billing_unknown_price = $unknownPrice;
                    $notification = BillingNotification::for($workspace, BillingNotification::UNKNOWN_PRICE);
                }
            } elseif ($workspace->billing_unknown_price !== null && $plan !== self::FREE) {
                $workspace->billing_unknown_price = null;
            }

            $workspace->plan = $plan;
            $workspace->save();

            if ($old !== $plan) {
                Log::info('billing.plan_changed', ['workspace_id' => $workspace->id, 'from' => $old, 'to' => $plan]);

                if ($plan === self::FREE && $unknownPrice === null) {
                    $notification = BillingNotification::for($workspace, BillingNotification::DOWNGRADED, plan: $old);
                }
            }

            // AI credit limits follow the plan at once (upgrade: usable now).
            $this->credits->balanceFor($workspace);

            return $plan;
        });

        $this->notifyOwner($workspace, $notification);

        return $plan;
    }

    /**
     * invoice.payment_failed: start the grace period (once) and tell the
     * billing owner. The plan stays until the grace period ends.
     */
    public function paymentFailed(Workspace $workspace): void
    {
        DB::transaction(function () use ($workspace): void {
            $workspace = $this->lock($workspace);
            $subscription = $this->subscription($workspace);

            // Only a paid plan has something to keep (a failed first Checkout
            // payment never started one).
            if ($subscription === null || $subscription->ended() || $workspace->plan === self::FREE) {
                return;
            }

            $this->beginGrace($workspace, $workspace->plan);
            $workspace->save();
        });
    }

    /**
     * invoice.paid: an outstanding payment was collected.
     */
    public function paymentSucceeded(Workspace $workspace): string
    {
        $this->clearGrace($workspace);

        return $this->apply($workspace);
    }

    /**
     * A new subscription started from Checkout: any old failure is history.
     */
    public function subscriptionStarted(Workspace $workspace): string
    {
        $this->clearGrace($workspace);

        return $this->apply($workspace);
    }

    /**
     * Workspaces whose grace period ended: drop to free. Returns how many.
     */
    public function expireGracePeriods(): int
    {
        $count = 0;

        Workspace::query()
            ->whereNotNull('billing_grace_ends_at')
            ->where('billing_grace_ends_at', '<=', now())
            ->where('plan', '!=', self::FREE)
            ->orderBy('id')
            ->each(function (Workspace $workspace) use (&$count): void {
                if ($this->apply($workspace) === self::FREE) {
                    $count++;
                }
            });

        return $count;
    }

    /**
     * Card-free trials: remind the billing owner a few days before the end,
     * then drop to free unless a subscription took over. Returns how many
     * dropped.
     */
    public function expireTrials(): int
    {
        $reminderDays = max(0, (int) config('billing.trial.reminder_days', 3));

        Workspace::query()
            ->whereNull('trial_reminded_at')
            ->whereNotNull('trial_ends_at')
            ->where('trial_ends_at', '>', now())
            ->where('trial_ends_at', '<=', now()->addDays($reminderDays))
            ->orderBy('id')
            ->each(function (Workspace $workspace): void {
                if ($this->hasValidSubscription($workspace)) {
                    return;
                }

                $claimed = Workspace::query()->whereKey($workspace->id)->whereNull('trial_reminded_at')
                    ->update(['trial_reminded_at' => now()]);

                if ($claimed === 1) {
                    $this->notifyOwner($workspace, BillingNotification::for(
                        $workspace,
                        BillingNotification::TRIAL_ENDING,
                        $workspace->trial_ends_at?->toIso8601String(),
                        (string) config('billing.trial.plan'),
                    ));
                }
            });

        $count = 0;

        Workspace::query()
            ->whereNotNull('trial_ends_at')
            ->where('trial_ends_at', '<=', now())
            ->where('plan', '!=', self::FREE)
            ->orderBy('id')
            ->each(function (Workspace $workspace) use (&$count): void {
                if ($this->apply($workspace) === self::FREE) {
                    $count++;
                }
            });

        return $count;
    }

    public function subscription(Workspace $workspace): ?Subscription
    {
        return $workspace->subscriptions()
            ->where('type', (string) config('billing.subscription', 'default'))
            ->orderByDesc('created_at')
            ->orderByDesc('id')
            ->first();
    }

    public function hasValidSubscription(Workspace $workspace): bool
    {
        $subscription = $this->subscription($workspace);

        return $subscription !== null && $this->paying($subscription);
    }

    /**
     * @return array{0: string, 1: string|null} [plan, unknown price id]
     */
    protected function resolve(Workspace $workspace, ?Subscription $subscription): array
    {
        if ($subscription !== null && ! $subscription->ended()) {
            $failed = $workspace->payment_failed_at !== null;
            $inGrace = $workspace->billing_grace_ends_at !== null && $workspace->billing_grace_ends_at->isFuture();

            if ($this->paying($subscription) || $this->failedPaymentStatus($subscription)) {
                if (! $failed || $inGrace) {
                    $plan = $this->plans->planForPrice($subscription->stripe_price);

                    return $plan === null ? [self::FREE, (string) $subscription->stripe_price] : [$plan, null];
                }
            }
        }

        if ($workspace->trial_ends_at !== null && $workspace->trial_ends_at->isFuture()) {
            return [(string) config('billing.trial.plan', self::FREE), null];
        }

        return [self::FREE, null];
    }

    /**
     * Active, trialing, or cancelled at period end but still paid for.
     */
    protected function paying(Subscription $subscription): bool
    {
        return in_array($subscription->stripe_status, [StripeSubscription::STATUS_ACTIVE, StripeSubscription::STATUS_TRIALING], true)
            || ($subscription->onGracePeriod() && ! $this->failedPaymentStatus($subscription));
    }

    protected function failedPaymentStatus(?Subscription $subscription): bool
    {
        return $subscription !== null && in_array($subscription->stripe_status, [
            StripeSubscription::STATUS_PAST_DUE,
            StripeSubscription::STATUS_UNPAID,
        ], true);
    }

    /**
     * Start the grace period on the locked workspace (no-op if one is already
     * running or has run for this failure). Doesn't save.
     */
    protected function beginGrace(Workspace $workspace, string $plan): void
    {
        if ($workspace->payment_failed_at !== null || $plan === self::FREE) {
            return;
        }

        $endsAt = now()->addDays(max(0, (int) config('billing.grace_days', 7)));

        $workspace->payment_failed_at = now();
        $workspace->billing_grace_ends_at = $endsAt;

        $this->notifyOwner($workspace, BillingNotification::for(
            $workspace,
            BillingNotification::PAYMENT_FAILED,
            $endsAt->toIso8601String(),
            $plan,
        ));
    }

    protected function clearGrace(Workspace $workspace): void
    {
        Workspace::query()->whereKey($workspace->id)->update([
            'payment_failed_at' => null,
            'billing_grace_ends_at' => null,
        ]);
    }

    protected function notifyOwner(Workspace $workspace, ?BillingNotification $notification): void
    {
        // Queued after the surrounding transaction commits (WorkspaceNotification).
        if ($notification !== null) {
            $workspace->owner?->notify($notification);
        }
    }

    protected function lock(Workspace $workspace): Workspace
    {
        return Workspace::query()->lockForUpdate()->findOrFail($workspace->id);
    }
}
