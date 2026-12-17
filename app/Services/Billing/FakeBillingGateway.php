<?php

namespace App\Services\Billing;

use App\Models\Workspace;

/**
 * BILLING_DRIVER=fake: no network. Returns URLs shaped like Stripe's hosted
 * pages (e2e stubs them with page.route) and records every call for tests.
 */
class FakeBillingGateway implements BillingGateway
{
    /** @var array<int, array<string, mixed>> */
    public array $checkouts = [];

    /** @var array<int, array<string, mixed>> */
    public array $portals = [];

    public function checkoutUrl(Workspace $workspace, string $price, string $successUrl, string $cancelUrl): string
    {
        $this->checkouts[] = [
            'workspace_id' => $workspace->id,
            'price' => $price,
            'success_url' => $successUrl,
            'cancel_url' => $cancelUrl,
        ];

        return 'https://checkout.stripe.com/c/pay/cs_test_fake_'.$workspace->id.'_'.rawurlencode($price);
    }

    public function portalUrl(Workspace $workspace, string $returnUrl, ?string $changeToPrice = null): string
    {
        $this->portals[] = [
            'workspace_id' => $workspace->id,
            'return_url' => $returnUrl,
            'change_to_price' => $changeToPrice,
        ];

        $url = 'https://billing.stripe.com/p/session/test_fake_'.$workspace->id;

        return $changeToPrice === null ? $url : $url.'?flow=subscription_update_confirm&price='.rawurlencode($changeToPrice);
    }
}
