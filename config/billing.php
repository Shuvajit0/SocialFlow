<?php

/*
|--------------------------------------------------------------------------
| Billing (Stripe through Laravel Cashier)
|--------------------------------------------------------------------------
|
| docs/PLAN.md, "Billing". A workspace is the Stripe customer; its billing
| owner is workspaces.owner_id. The plan limits themselves live in
| config/plans.php; this file only maps Stripe prices to those plans.
|
| driver: "stripe" (Cashier, real API calls) or "fake" (tests, e2e and local
| development: deterministic Checkout / Portal URLs, no network).
|
| prices: one Stripe Price ID per paid plan and interval. A webhook carrying a
| price that is not listed here puts the workspace on the free plan and tells
| the billing owner (App\Services\Billing\BillingSync).
|
| display: what the billing page shows next to each price. Keep it in step
| with the Stripe prices; it is never sent to Stripe.
|
| grace_days: after a failed payment the paid plan stays this long, then the
| workspace drops to free (until a payment succeeds).
|
| trial: card-free trial a user gets once, on the first workspace they own.
|
*/

return [
    'driver' => env('BILLING_DRIVER', 'stripe'),

    'subscription' => 'default',

    'plans' => ['starter', 'pro', 'agency'],

    'intervals' => ['monthly', 'yearly'],

    'prices' => [
        'starter' => [
            'monthly' => env('STRIPE_PRICE_STARTER_MONTHLY'),
            'yearly' => env('STRIPE_PRICE_STARTER_YEARLY'),
        ],
        'pro' => [
            'monthly' => env('STRIPE_PRICE_PRO_MONTHLY'),
            'yearly' => env('STRIPE_PRICE_PRO_YEARLY'),
        ],
        'agency' => [
            'monthly' => env('STRIPE_PRICE_AGENCY_MONTHLY'),
            'yearly' => env('STRIPE_PRICE_AGENCY_YEARLY'),
        ],
    ],

    // Amounts in the currency's minor unit (cents).
    'display' => [
        'currency' => env('BILLING_DISPLAY_CURRENCY', 'usd'),
        'starter' => ['monthly' => 1500, 'yearly' => 15000],
        'pro' => ['monthly' => 3900, 'yearly' => 39000],
        'agency' => ['monthly' => 9900, 'yearly' => 99000],
    ],

    'grace_days' => (int) env('BILLING_GRACE_DAYS', 7),

    'trial' => [
        'plan' => env('BILLING_TRIAL_PLAN', 'pro'),
        'days' => (int) env('BILLING_TRIAL_DAYS', 14),
        // The billing owner is told this many days before the trial ends.
        'reminder_days' => 3,
    ],

    // Stripe Tax on Checkout, tax ID (VAT) collection and the business name
    // on invoices.
    'tax' => (bool) env('BILLING_TAX', true),
];
