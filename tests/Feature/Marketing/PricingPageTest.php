<?php

use App\Models\User;
use Inertia\Testing\AssertableInertia as Assert;

beforeEach(function () {
    config([
        'billing.prices.starter' => ['monthly' => 'price_sm', 'yearly' => 'price_sy'],
        'billing.prices.pro' => ['monthly' => 'price_pm', 'yearly' => 'price_py'],
        'billing.prices.agency' => ['monthly' => 'price_am', 'yearly' => 'price_ay'],
    ]);
});

it('shows every plan, price and limit exactly as configured', function () {
    $this->get('/pricing')
        ->assertOk()
        ->assertInertia(function (Assert $page) {
            $page->component('pricing')
                ->where('currency', strtolower(config('billing.display.currency')))
                ->where('interval', 'monthly')
                ->has('plans', 1 + count(config('billing.plans')))
                ->where('plans.0.key', 'free')
                ->where('plans.0.prices.monthly', null);

            foreach (['free', ...config('billing.plans')] as $i => $key) {
                $plan = config("plans.plans.{$key}");

                $page->where("plans.{$i}.key", $key)
                    ->where("plans.{$i}.channels", $plan['max_channels'])
                    ->where("plans.{$i}.members", $plan['max_members'])
                    ->where("plans.{$i}.clients", $plan['max_clients'])
                    ->where("plans.{$i}.ai_text_credits", $plan['ai']['text_credits'])
                    ->where("plans.{$i}.agent", (bool) ($plan['agent']['enabled'] ?? false))
                    ->where("plans.{$i}.scheduled_reports", (bool) ($plan['reports']['scheduled'] ?? false))
                    ->where("plans.{$i}.trial", $key === config('billing.trial.plan'));

                if ($key !== 'free') {
                    $monthly = config("billing.display.{$key}.monthly");
                    $yearly = config("billing.display.{$key}.yearly");

                    $page->where("plans.{$i}.prices.monthly.amount", $monthly)
                        ->where("plans.{$i}.prices.monthly.available", true)
                        ->where("plans.{$i}.prices.yearly.amount", $yearly)
                        ->where("plans.{$i}.prices.yearly.per_month", intdiv($yearly, 12))
                        ->where("plans.{$i}.prices.yearly.saving_percent", (int) round(100 - $yearly * 100 / ($monthly * 12)));
                }
            }
        });
});

it('follows a price or limit change in config without touching the page', function () {
    config([
        'billing.display.pro' => ['monthly' => 4900, 'yearly' => 47040],
        'billing.display.currency' => 'EUR',
        'plans.plans.pro.max_channels' => 25,
        'plans.plans.pro.ai.text_credits' => 3000,
    ]);

    $this->get('/pricing')->assertInertia(fn (Assert $page) => $page
        ->where('currency', 'eur')
        ->where('plans.2.key', 'pro')
        ->where('plans.2.prices.monthly.amount', 4900)
        ->where('plans.2.prices.yearly.amount', 47040)
        ->where('plans.2.prices.yearly.per_month', 3920)
        ->where('plans.2.prices.yearly.saving_percent', 20)
        ->where('plans.2.channels', 25)
        ->where('plans.2.ai_text_credits', 3000));
});

it('sends unlimited limits as null', function () {
    config(['plans.plans.agency.max_members' => null, 'plans.plans.agency.max_clients' => null]);

    $this->get('/pricing')->assertInertia(fn (Assert $page) => $page
        ->where('plans.3.key', 'agency')
        ->where('plans.3.members', null)
        ->where('plans.3.clients', null));
});

it('marks a price without a Stripe price as unavailable', function () {
    config(['billing.prices.starter.yearly' => null]);

    $this->get('/pricing')->assertInertia(fn (Assert $page) => $page
        ->where('plans.1.key', 'starter')
        ->where('plans.1.prices.monthly.available', true)
        ->where('plans.1.prices.yearly.available', false));
});

it('drops a plan removed from billing.plans', function () {
    config(['billing.plans' => ['starter', 'pro']]);

    $this->get('/pricing')->assertInertia(fn (Assert $page) => $page
        ->has('plans', 3)
        ->where('plans.2.key', 'pro'));
});

it('offers the configured trial', function () {
    config(['billing.trial.plan' => 'agency', 'billing.trial.days' => 21]);

    $this->get('/pricing')->assertInertia(fn (Assert $page) => $page
        ->where('trial', ['plan' => 'agency', 'plan_name' => 'Agency', 'days' => 21])
        ->where('plans.2.trial', false)
        ->where('plans.3.trial', true));
});

it('offers no trial when it is turned off', function () {
    config(['billing.trial.days' => 0]);

    $this->get('/pricing')->assertInertia(fn (Assert $page) => $page
        ->where('trial', ['plan' => null, 'plan_name' => null, 'days' => 0])
        ->where('plans.2.trial', false));
});

it('opens on the yearly prices with ?interval=yearly', function () {
    $this->get('/pricing?interval=yearly')->assertInertia(fn (Assert $page) => $page->where('interval', 'yearly'));
    $this->get('/pricing?interval=weekly')->assertInertia(fn (Assert $page) => $page->where('interval', 'monthly'));
});

it('is public, and the same for signed-in users', function () {
    $this->actingAs(User::factory()->withWorkspace()->create())
        ->get('/pricing')
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page->component('pricing'));
});

it('has a pricing FAQ in JSON-LD', function () {
    $html = $this->get('/pricing')->getContent();

    expect($html)->toContain('"@type":"FAQPage"')
        ->and($html)->not->toContain('aggregateRating');
});

it('answers "How do I pay?" without naming a payment provider', function () {
    $response = $this->get('/pricing')->assertOk();

    $faq = collect($response->viewData('page')['props']['faq'])->firstWhere('question', 'How do I pay?');
    expect($faq['answer'])->toBe('Pay by card through a secure checkout. Taxes may apply depending on your country.');

    // The provider isn't final: no name in the page, its props or its source.
    $html = $response->getContent();
    $source = (string) file_get_contents(resource_path('js/pages/pricing.tsx'));

    foreach (['Stripe', 'Paddle', 'PayPal', 'Lemon Squeezy', 'Braintree'] as $provider) {
        expect($html)->not->toContain($provider)
            ->and($source)->not->toContain($provider);
    }
});

it('sends the email box to the sign-up form with the address filled in', function () {
    $form = (string) file_get_contents(resource_path('js/components/marketing/start-email-form.tsx'));

    // No magic link: the box only opens /register?email=… .
    expect($form)->toContain('register.url({ query: { email: value } })');

    $this->get('/register?email=ana@example.com')
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->component('auth/register')
            ->where('email', 'ana@example.com'));
});
