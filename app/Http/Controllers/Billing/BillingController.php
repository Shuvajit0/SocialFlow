<?php

namespace App\Http\Controllers\Billing;

use App\Http\Controllers\Controller;
use App\Models\Channel;
use App\Models\Workspace;
use App\Services\Ai\AiCredits;
use App\Services\Billing\BillingGateway;
use App\Services\Billing\BillingPlans;
use App\Services\Billing\BillingSync;
use App\Services\Plans\PlanLimits;
use App\Support\CurrentWorkspace;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response;
use Laravel\Cashier\Subscription;
use Symfony\Component\HttpFoundation\Response as HttpResponse;

/**
 * The billing page (docs/PLAN.md, "Billing"): the billing owner only. Paying,
 * cards, cancelling and invoices happen on Stripe's hosted pages; the plan
 * itself changes when the webhook arrives (BillingSync), never here.
 */
class BillingController extends Controller
{
    public function __construct(
        protected BillingPlans $plans,
        protected BillingSync $sync,
        protected BillingGateway $gateway,
    ) {}

    public function show(Request $request, PlanLimits $limits, AiCredits $credits): Response
    {
        $workspace = $this->workspace();
        Gate::authorize('manageBilling', $workspace);

        $subscription = $this->sync->subscription($workspace);
        $current = $subscription !== null && ! $subscription->ended() ? $this->plans->forPrice($subscription->stripe_price) : null;
        $ai = $credits->summary($workspace);
        $locked = $limits->lockedChannelIds($workspace);

        return Inertia::render('billing/index', [
            'billing' => [
                'plan' => $workspace->plan,
                'status' => $this->status($workspace, $subscription),
                'interval' => $current['interval'] ?? null,
                'subscribed_plan' => $current['plan'] ?? null,
                'trial_ends_at' => $workspace->trial_ends_at?->isFuture() ? $workspace->trial_ends_at->toIso8601String() : null,
                'grace_ends_at' => $workspace->billing_grace_ends_at?->toIso8601String(),
                // After an ownership transfer: add a card before this date.
                'payment_method_due_at' => $workspace->payment_method_due_at?->toIso8601String(),
                'ends_at' => $subscription?->ends_at?->toIso8601String(),
                'has_subscription' => $this->hasSubscription($subscription),
                'has_customer' => $workspace->hasStripeId(),
                'checkout' => $request->query('checkout') === 'success' ? 'success' : null,
            ],
            'usage' => [
                'seats' => ['used' => $limits->seatsUsed($workspace), 'limit' => $limits->maxMembers($workspace)],
                'clients' => ['used' => $limits->clientsUsed($workspace), 'limit' => $limits->maxClients($workspace)],
                'channels' => ['used' => $limits->channelsUsed($workspace), 'limit' => $limits->maxChannels($workspace)],
                'ai_credits' => ['used' => $ai['used'], 'limit' => $ai['limit'], 'remaining' => $ai['remaining'], 'resets_at' => $ai['resets_at']],
            ],
            // Oldest first: the order that decides which stay active by default.
            'channels' => Channel::query()->orderBy('created_at')->orderBy('id')->get()->map(fn (Channel $c) => [
                'id' => $c->id,
                'name' => $c->name,
                'provider' => $c->provider->value,
                'locked' => in_array($c->id, $locked, true),
                'keep_active' => $c->keep_active,
            ])->values(),
            'status' => $request->session()->get('status'),
            'plans' => $this->planCards(),
            'currency' => $this->plans->displayCurrency(),
        ]);
    }

    /**
     * The billing owner picks which channels stay active when the plan
     * allows fewer than are connected; the rest are locked (nothing is
     * deleted). Unpicked slots go to the oldest channels.
     */
    public function keepChannels(Request $request, PlanLimits $limits): RedirectResponse
    {
        $workspace = $this->workspace();
        Gate::authorize('manageBilling', $workspace);

        $max = $limits->maxChannels($workspace);

        $data = $request->validate([
            'channel_ids' => ['required', 'array', 'min:1', ...($max === null ? [] : ['max:'.$max])],
            'channel_ids.*' => ['integer', 'distinct'],
        ], [
            'channel_ids.max' => $max === null ? '' : "Your plan allows {$max} active ".($max === 1 ? 'channel' : 'channels').'.',
        ]);

        $ids = array_map('intval', $data['channel_ids']);

        // Workspace scoped: another workspace's channel is unknown here.
        if (Channel::query()->whereKey($ids)->count() !== count($ids)) {
            throw ValidationException::withMessages(['channel_ids' => 'Choose channels of this workspace.']);
        }

        DB::transaction(function () use ($ids): void {
            Channel::query()->whereKeyNot($ids)->update(['keep_active' => false]);
            Channel::query()->whereKey($ids)->update(['keep_active' => true]);
        });

        return back()->with('status', 'Active channels saved.');
    }

    /**
     * Upgrade / subscribe: a new subscription goes through Stripe Checkout;
     * an existing one changes plan in the Customer Portal (Stripe shows the
     * proration and handles card authentication).
     */
    public function checkout(Request $request): HttpResponse
    {
        $workspace = $this->workspace();
        Gate::authorize('manageBilling', $workspace);

        $data = $request->validate([
            'plan' => ['required', 'string', Rule::in($this->plans->paidPlans())],
            'interval' => ['required', 'string', Rule::in($this->plans->intervals())],
        ]);

        $price = $this->plans->priceFor($data['plan'], $data['interval'])
            ?? throw ValidationException::withMessages(['plan' => 'This plan is not available yet.']);

        $subscription = $this->sync->subscription($workspace);
        $returnUrl = route('billing.show');

        if ($this->hasSubscription($subscription)) {
            if ($subscription->stripe_price === $price) {
                throw ValidationException::withMessages(['plan' => 'You are already on this plan.']);
            }

            return Inertia::location($this->gateway->portalUrl($workspace, $returnUrl, $price));
        }

        return Inertia::location($this->gateway->checkoutUrl(
            $workspace,
            $price,
            route('billing.show', ['checkout' => 'success']),
            $returnUrl,
        ));
    }

    /**
     * Card, cancellation, invoices and tax IDs: Stripe's Customer Portal.
     */
    public function portal(): HttpResponse
    {
        $workspace = $this->workspace();
        Gate::authorize('manageBilling', $workspace);

        return Inertia::location($this->gateway->portalUrl($workspace, route('billing.show')));
    }

    /**
     * @phpstan-assert-if-true Subscription $subscription
     */
    protected function hasSubscription(?Subscription $subscription): bool
    {
        return $subscription !== null && ! $subscription->ended() && ! $subscription->incomplete()
            && $subscription->stripe_status !== 'incomplete_expired';
    }

    protected function status(Workspace $workspace, ?Subscription $subscription): string
    {
        if ($workspace->payment_failed_at !== null && $workspace->plan !== BillingSync::FREE) {
            return 'grace';
        }

        if ($this->hasSubscription($subscription)) {
            return $subscription->onGracePeriod() ? 'cancelling' : 'active';
        }

        if ($workspace->trial_ends_at?->isFuture()) {
            return 'trial';
        }

        return $workspace->plan === BillingSync::FREE ? 'free' : 'active';
    }

    /**
     * Every plan with its limits (config/plans.php) and display prices.
     *
     * @return array<int, array<string, mixed>>
     */
    protected function planCards(): array
    {
        $cards = [];

        foreach (['free', ...$this->plans->paidPlans()] as $key) {
            $plan = (array) config("plans.plans.{$key}", []);
            $prices = [];

            foreach ($this->plans->intervals() as $interval) {
                $prices[$interval] = $key === 'free' ? null : [
                    'amount' => $this->plans->displayAmount($key, $interval),
                    'available' => $this->plans->priceFor($key, $interval) !== null,
                ];
            }

            $cards[] = [
                'key' => $key,
                'name' => ucfirst($key),
                // null = unlimited (config/plans.php), so no `?? 0` here.
                'channels' => array_key_exists('max_channels', $plan) ? $plan['max_channels'] : 0,
                'members' => array_key_exists('max_members', $plan) ? $plan['max_members'] : 0,
                'clients' => array_key_exists('max_clients', $plan) ? $plan['max_clients'] : 0,
                'ai_text_credits' => (int) ($plan['ai']['text_credits'] ?? 0),
                'agent' => (bool) ($plan['agent']['enabled'] ?? false),
                'scheduled_reports' => (bool) ($plan['reports']['scheduled'] ?? false),
                'prices' => $prices,
            ];
        }

        return $cards;
    }

    protected function workspace(): Workspace
    {
        return app(CurrentWorkspace::class)->get() ?? abort(404);
    }
}
