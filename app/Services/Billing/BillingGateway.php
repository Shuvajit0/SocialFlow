<?php

namespace App\Services\Billing;

use App\Models\Workspace;
use Carbon\CarbonImmutable;

/**
 * The hosted Stripe pages (we never show a card form ourselves).
 * StripeBillingGateway calls Stripe; FakeBillingGateway (BILLING_DRIVER=fake)
 * returns deterministic URLs without network, for tests, e2e and local work.
 */
interface BillingGateway
{
    /**
     * A Stripe Checkout URL for a new subscription to the given price.
     */
    public function checkoutUrl(Workspace $workspace, string $price, string $successUrl, string $cancelUrl): string;

    /**
     * A Customer Portal URL (card, cancel, invoices, tax IDs). With
     * $changeToPrice the portal opens straight on "confirm plan change" for
     * the workspace's current subscription.
     */
    public function portalUrl(Workspace $workspace, string $returnUrl, ?string $changeToPrice = null): string;

    /**
     * Cancel the workspace's subscription right away (workspace deletion), no
     * proration refund. A no-op without one.
     */
    public function cancelNow(Workspace $workspace): void;

    /**
     * Copy the billing owner's email and the workspace name onto the Stripe
     * customer (after an ownership transfer). A no-op without a customer.
     */
    public function syncCustomer(Workspace $workspace): void;

    /**
     * Remove every saved payment method from the Stripe customer, so the
     * previous billing owner's card is never charged again.
     *
     * @return int how many were removed
     */
    public function detachPaymentMethods(Workspace $workspace): int;

    /**
     * When the current subscription next renews (and needs a card), or null
     * without an active, renewing subscription.
     */
    public function nextRenewalAt(Workspace $workspace): ?CarbonImmutable;
}
