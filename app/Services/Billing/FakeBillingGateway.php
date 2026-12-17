<?php

namespace App\Services\Billing;

use App\Models\Workspace;
use Carbon\CarbonImmutable;
use RuntimeException;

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

    /**
     * Saved payment methods per Stripe customer ID (tests attach some).
     *
     * @var array<string, list<string>>
     */
    public array $paymentMethods = [];

    /** @var array<string, array{email: string|null, name: string|null}> */
    public array $customers = [];

    /** @var list<int> workspace IDs whose subscription was cancelled now */
    public array $cancelled = [];

    /** @var array<string, CarbonImmutable> next renewal per customer */
    public array $renewals = [];

    /** Makes the next call throw (tests: Stripe down). */
    public bool $failNext = false;

    public function attachPaymentMethod(string $customer, string $paymentMethod): void
    {
        $this->paymentMethods[$customer][] = $paymentMethod;
    }

    public function cancelNow(Workspace $workspace): void
    {
        $this->maybeFail();
        $subscription = $workspace->subscription((string) config('billing.subscription', 'default'));

        if ($subscription !== null) {
            // Like Cashier's cancelNow(): the local row ends now.
            $subscription->forceFill(['stripe_status' => 'canceled', 'ends_at' => now()])->save();
            $this->cancelled[] = $workspace->id;
        }
    }

    public function syncCustomer(Workspace $workspace): void
    {
        $this->maybeFail();

        if ($workspace->stripe_id !== null) {
            $this->customers[$workspace->stripe_id] = ['email' => $workspace->stripeEmail(), 'name' => $workspace->stripeName()];
        }
    }

    public function detachPaymentMethods(Workspace $workspace): int
    {
        $this->maybeFail();

        if ($workspace->stripe_id === null) {
            return 0;
        }

        $count = count($this->paymentMethods[$workspace->stripe_id] ?? []);
        $this->paymentMethods[$workspace->stripe_id] = [];

        return $count;
    }

    public function nextRenewalAt(Workspace $workspace): ?CarbonImmutable
    {
        $subscription = $workspace->subscription((string) config('billing.subscription', 'default'));

        if ($subscription === null || ! $subscription->valid() || $subscription->ends_at !== null) {
            return null;
        }

        return $this->renewals[(string) $workspace->stripe_id] ?? CarbonImmutable::now()->addDays(20)->startOfDay();
    }

    protected function maybeFail(): void
    {
        if ($this->failNext) {
            $this->failNext = false;

            throw new RuntimeException('Fake Stripe is down.');
        }
    }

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
