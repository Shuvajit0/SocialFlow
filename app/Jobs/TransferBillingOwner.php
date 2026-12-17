<?php

namespace App\Jobs;

use App\Models\User;
use App\Models\Workspace;
use App\Notifications\BillingNotification;
use App\Notifications\OwnershipTransferredNotification;
use App\Services\Billing\BillingGateway;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;

/**
 * The Stripe side of an ownership transfer (OwnershipTransfer), on the queue
 * so Stripe being slow or down never blocks the transfer; retried.
 *
 * Idempotent: syncing the customer and detaching cards again changes nothing,
 * and the notifications go out on the final step only.
 */
class TransferBillingOwner implements ShouldQueue
{
    use Dispatchable, Queueable;

    public int $tries = 5;

    /** @var array<int, int> */
    public array $backoff = [30, 120, 600, 1800];

    public function __construct(public int $workspaceId, public int $previousOwnerId) {}

    public function handle(BillingGateway $billing): void
    {
        $workspace = Workspace::query()->with('owner')->find($this->workspaceId);

        if ($workspace === null || $workspace->owner === null) {
            return;
        }

        $dueAt = null;

        if ($workspace->stripe_id !== null) {
            $billing->syncCustomer($workspace);
            // The previous owner's card must never be charged again.
            $billing->detachPaymentMethods($workspace);
            $dueAt = $billing->nextRenewalAt($workspace);
        }

        $workspace->forceFill(['payment_method_due_at' => $dueAt])->save();

        $workspace->owner->notify(BillingNotification::for(
            $workspace,
            BillingNotification::OWNERSHIP_RECEIVED,
            $dueAt?->toIso8601String(),
        ));

        $previous = User::find($this->previousOwnerId);

        if ($previous !== null && $previous->id !== $workspace->owner_id) {
            $previous->notify(new OwnershipTransferredNotification($workspace->id, $workspace->name, $workspace->owner->name));
        }
    }
}
