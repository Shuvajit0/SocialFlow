<?php

namespace App\Http\Controllers\Billing;

use App\Models\Workspace;
use App\Services\Billing\BillingSync;
use Carbon\CarbonImmutable;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Laravel\Cashier\Cashier;
use Laravel\Cashier\Http\Controllers\WebhookController;
use Symfony\Component\HttpFoundation\Response;

/**
 * Stripe webhooks (docs/PLAN.md, "Billing"). The signature is checked by
 * VerifyStripeSignature (route middleware). Cashier's handlers keep the
 * subscriptions table in step; BillingSync then sets the workspace's plan.
 *
 * - Idempotent: the event ID goes into stripe_webhook_events in the same
 *   transaction as its effects; a repeat delivery finds it and changes
 *   nothing. If handling throws, the transaction rolls back and Stripe
 *   retries later.
 * - Ordered: a subscription event older than the last one applied to that
 *   subscription (subscriptions.stripe_event_at) is skipped, so a late
 *   delivery can't bring back a stale status.
 */
class StripeWebhookController extends WebhookController
{
    protected const SUBSCRIPTION_EVENTS = [
        'customer.subscription.created',
        'customer.subscription.updated',
        'customer.subscription.deleted',
    ];

    public function __construct(protected BillingSync $sync)
    {
        // No parent::__construct(): the signature middleware is on the route
        // (400 instead of Cashier's 403).
    }

    public function handleWebhook(Request $request)
    {
        $payload = json_decode($request->getContent(), true);

        if (! is_array($payload) || ! is_string($payload['id'] ?? null) || ! is_string($payload['type'] ?? null)) {
            return new Response('Invalid payload.', 400);
        }

        return DB::transaction(function () use ($request, $payload): Response {
            $recorded = DB::table('stripe_webhook_events')->insertOrIgnore([
                'id' => $payload['id'],
                'type' => mb_substr($payload['type'], 0, 255),
                'created_at' => now(),
            ]);

            if ($recorded === 0) {
                return new Response('Already handled', 200);
            }

            if (in_array($payload['type'], self::SUBSCRIPTION_EVENTS, true) && $this->isStale($payload)) {
                return new Response('Stale event skipped', 200);
            }

            $response = parent::handleWebhook($request);

            if (in_array($payload['type'], self::SUBSCRIPTION_EVENTS, true)) {
                $this->markApplied($payload);
            }

            return $response;
        });
    }

    protected function handleCustomerSubscriptionCreated(array $payload)
    {
        $response = parent::handleCustomerSubscriptionCreated($payload);

        if ($workspace = $this->workspaceFor($payload)) {
            $this->sync->subscriptionStarted($workspace);
        }

        return $response;
    }

    protected function handleCustomerSubscriptionUpdated(array $payload)
    {
        $response = parent::handleCustomerSubscriptionUpdated($this->withCancelAt($payload));

        if ($workspace = $this->workspaceFor($payload)) {
            $this->sync->apply($workspace);
        }

        return $response ?? $this->successMethod();
    }

    protected function handleCustomerSubscriptionDeleted(array $payload)
    {
        $response = parent::handleCustomerSubscriptionDeleted($payload);

        if ($workspace = $this->workspaceFor($payload)) {
            $this->sync->apply($workspace);
        }

        return $response;
    }

    protected function handleInvoicePaymentFailed(array $payload)
    {
        if ($workspace = $this->workspaceFor($payload)) {
            $this->sync->paymentFailed($workspace);
        }

        return $this->successMethod();
    }

    protected function handleInvoicePaid(array $payload)
    {
        if ($workspace = $this->workspaceFor($payload)) {
            $this->sync->paymentSucceeded($workspace);
            $this->paymentMethodAdded($workspace);
        }

        return $this->successMethod();
    }

    /**
     * Cashier would fetch the default payment method from Stripe here; the
     * card is managed in the Customer Portal and not shown in the app. A
     * default payment method clears the "add your card" banner of a new
     * billing owner.
     */
    protected function handleCustomerUpdated(array $payload)
    {
        $object = $payload['data']['object'] ?? [];
        $default = $object['invoice_settings']['default_payment_method'] ?? $object['default_source'] ?? null;
        $customer = $object['id'] ?? null;

        if ($default !== null && is_string($customer) && ($workspace = Cashier::findBillable($customer)) instanceof Workspace) {
            $this->paymentMethodAdded($workspace);
        }

        return $this->successMethod();
    }

    /**
     * A card was added in the Customer Portal (after an ownership transfer).
     */
    protected function handlePaymentMethodAttached(array $payload)
    {
        if ($workspace = $this->workspaceFor($payload)) {
            $this->paymentMethodAdded($workspace);
        }

        return $this->successMethod();
    }

    protected function paymentMethodAdded(Workspace $workspace): void
    {
        if ($workspace->payment_method_due_at !== null) {
            $workspace->forceFill(['payment_method_due_at' => null])->save();
        }
    }

    protected function handlePaymentMethodAutomaticallyUpdated(array $payload)
    {
        return $this->successMethod();
    }

    /**
     * For "cancel at period end" Cashier asks Stripe's API for the period end;
     * the event already carries it (cancel_at, or the item's
     * current_period_end), so hand Cashier that date instead: no API call
     * inside the webhook.
     *
     * @param  array<string, mixed>  $payload
     * @return array<string, mixed>
     */
    protected function withCancelAt(array $payload): array
    {
        $object = $payload['data']['object'] ?? [];

        if (! ($object['cancel_at_period_end'] ?? false)) {
            return $payload;
        }

        $endsAt = $object['cancel_at'] ?? $object['items']['data'][0]['current_period_end'] ?? $object['current_period_end'] ?? null;

        if (is_int($endsAt)) {
            $payload['data']['object']['cancel_at_period_end'] = false;
            $payload['data']['object']['cancel_at'] = $endsAt;
        }

        return $payload;
    }

    /**
     * @param  array<string, mixed>  $payload
     */
    protected function workspaceFor(array $payload): ?Workspace
    {
        $customer = $payload['data']['object']['customer'] ?? null;
        $billable = is_string($customer) ? Cashier::findBillable($customer) : null;

        return $billable instanceof Workspace ? $billable : null;
    }

    /**
     * @param  array<string, mixed>  $payload
     */
    protected function isStale(array $payload): bool
    {
        $at = $this->eventTime($payload);
        $id = $payload['data']['object']['id'] ?? null;

        if ($at === null || ! is_string($id)) {
            return false;
        }

        $last = DB::table('subscriptions')->where('stripe_id', $id)->lockForUpdate()->value('stripe_event_at');

        return $last !== null && CarbonImmutable::parse($last)->greaterThan($at);
    }

    /**
     * @param  array<string, mixed>  $payload
     */
    protected function markApplied(array $payload): void
    {
        $at = $this->eventTime($payload);
        $id = $payload['data']['object']['id'] ?? null;

        if ($at !== null && is_string($id)) {
            DB::table('subscriptions')->where('stripe_id', $id)->update(['stripe_event_at' => $at]);
        }
    }

    /**
     * @param  array<string, mixed>  $payload
     */
    protected function eventTime(array $payload): ?CarbonImmutable
    {
        return is_int($payload['created'] ?? null) ? CarbonImmutable::createFromTimestamp($payload['created']) : null;
    }
}
