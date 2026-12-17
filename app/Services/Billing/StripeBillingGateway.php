<?php

namespace App\Services\Billing;

use App\Models\Workspace;
use Carbon\CarbonImmutable;
use Illuminate\Validation\ValidationException;

/**
 * Stripe Checkout and Customer Portal through Laravel Cashier.
 *
 * Tax: Cashier::calculateTaxes() (AppServiceProvider) turns on Stripe Tax and
 * tax ID collection on Checkout; Cashier then also saves the customer's name
 * from Checkout, and we ask it to save the billing address, so invoices carry
 * the business name, address and VAT ID.
 */
class StripeBillingGateway implements BillingGateway
{
    public function checkoutUrl(Workspace $workspace, string $price, string $successUrl, string $cancelUrl): string
    {
        $builder = $workspace->newSubscription((string) config('billing.subscription', 'default'), $price)
            ->allowPromotionCodes()
            ->withMetadata(['workspace_id' => (string) $workspace->id]);

        if (config('billing.tax')) {
            $builder->collectTaxIds();
        }

        $checkout = $builder->checkout([
            'success_url' => $successUrl,
            'cancel_url' => $cancelUrl,
            'billing_address_collection' => 'required',
            'customer_update' => ['address' => 'auto', 'name' => 'auto'],
            'client_reference_id' => (string) $workspace->id,
        ]);

        return (string) $checkout->asStripeCheckoutSession()->url;
    }

    public function portalUrl(Workspace $workspace, string $returnUrl, ?string $changeToPrice = null): string
    {
        $options = [];

        if ($changeToPrice !== null) {
            $subscription = $workspace->subscription((string) config('billing.subscription', 'default'));
            $item = $subscription?->items()->first();

            if ($subscription === null || $item === null) {
                throw ValidationException::withMessages(['plan' => 'There is no subscription to change.']);
            }

            $options['flow_data'] = [
                'type' => 'subscription_update_confirm',
                'subscription_update_confirm' => [
                    'subscription' => $subscription->stripe_id,
                    'items' => [['id' => $item->stripe_id, 'price' => $changeToPrice, 'quantity' => 1]],
                ],
                'after_completion' => [
                    'type' => 'redirect',
                    'redirect' => ['return_url' => $returnUrl],
                ],
            ];
        }

        $workspace->createOrGetStripeCustomer();

        return $workspace->billingPortalUrl($returnUrl, $options);
    }

    public function cancelNow(Workspace $workspace): void
    {
        $subscription = $workspace->subscription((string) config('billing.subscription', 'default'));

        if ($subscription !== null && ! $subscription->ended()) {
            $subscription->cancelNow();
        }
    }

    public function syncCustomer(Workspace $workspace): void
    {
        if ($workspace->hasStripeId()) {
            $workspace->syncStripeCustomerDetails();
        }
    }

    public function detachPaymentMethods(Workspace $workspace): int
    {
        if (! $workspace->hasStripeId()) {
            return 0;
        }

        $methods = $workspace->paymentMethods();
        $methods->each(fn ($method) => $method->delete());

        return $methods->count();
    }

    public function nextRenewalAt(Workspace $workspace): ?CarbonImmutable
    {
        $subscription = $workspace->subscription((string) config('billing.subscription', 'default'));

        if ($subscription === null || ! $subscription->valid() || $subscription->onGracePeriod()) {
            return null;
        }

        $stripe = $subscription->asStripeSubscription();
        $end = $stripe->items->data[0]->current_period_end ?? $stripe->current_period_end ?? null;

        return is_int($end) ? CarbonImmutable::createFromTimestamp($end) : null;
    }
}
