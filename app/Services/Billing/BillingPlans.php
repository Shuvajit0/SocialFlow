<?php

namespace App\Services\Billing;

/**
 * Stripe prices <-> plans, read from config/billing.php.
 */
class BillingPlans
{
    /**
     * Paid plans that can be bought, in display order.
     *
     * @return array<int, string>
     */
    public function paidPlans(): array
    {
        return array_values(array_filter(
            (array) config('billing.plans', []),
            fn (mixed $plan) => is_string($plan) && array_key_exists($plan, (array) config('plans.plans', [])),
        ));
    }

    /**
     * @return array<int, string>
     */
    public function intervals(): array
    {
        return array_values((array) config('billing.intervals', ['monthly', 'yearly']));
    }

    public function priceFor(string $plan, string $interval): ?string
    {
        $price = config("billing.prices.{$plan}.{$interval}");

        return is_string($price) && $price !== '' ? $price : null;
    }

    /**
     * The plan a Stripe price buys, or null for a price this app doesn't
     * know (never throws: the caller decides what an unknown price means).
     *
     * @return array{plan: string, interval: string}|null
     */
    public function forPrice(?string $price): ?array
    {
        if ($price === null || $price === '') {
            return null;
        }

        foreach ($this->paidPlans() as $plan) {
            foreach ($this->intervals() as $interval) {
                if ($this->priceFor($plan, $interval) === $price) {
                    return ['plan' => $plan, 'interval' => $interval];
                }
            }
        }

        return null;
    }

    public function planForPrice(?string $price): ?string
    {
        return $this->forPrice($price)['plan'] ?? null;
    }

    /**
     * Price shown on the billing page, in the currency's minor unit.
     */
    public function displayAmount(string $plan, string $interval): ?int
    {
        $amount = config("billing.display.{$plan}.{$interval}");

        return is_numeric($amount) ? (int) $amount : null;
    }

    public function displayCurrency(): string
    {
        return strtolower((string) config('billing.display.currency', 'usd'));
    }
}
