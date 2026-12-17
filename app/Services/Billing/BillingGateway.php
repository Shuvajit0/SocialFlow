<?php

namespace App\Services\Billing;

use App\Models\Workspace;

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
}
