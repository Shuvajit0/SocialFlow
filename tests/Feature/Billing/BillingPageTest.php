<?php

use App\Enums\WorkspaceRole;
use App\Models\User;
use App\Models\Workspace;
use App\Services\Billing\FakeBillingGateway;
use Illuminate\Support\Facades\Notification;
use Inertia\Testing\AssertableInertia as Assert;

beforeEach(function () {
    Notification::fake();
    [$this->workspace, $this->owner] = teamWorkspace('free');
    $this->gateway = app(FakeBillingGateway::class);
});

it('shows the billing owner the plan, usage and plans', function () {
    memberOf($this->workspace, WorkspaceRole::Editor);
    memberOf($this->workspace, WorkspaceRole::Client);

    $this->actingAs($this->owner)->get('/billing')
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->component('billing/index')
            ->where('billing.plan', 'free')
            ->where('billing.status', 'free')
            ->where('billing.has_subscription', false)
            ->where('usage.seats', ['used' => 1, 'limit' => 1])
            ->where('usage.clients', ['used' => 1, 'limit' => 1])
            ->where('usage.ai_credits.limit', 50)
            ->has('plans', 4)
            ->where('plans.2.key', 'pro')
            ->where('plans.2.ai_text_credits', 2000)
            ->where('plans.2.prices.monthly.available', true)
            ->where('plans.2.prices.monthly.amount', 3900)
            ->where('plans.3.key', 'agency')
            ->where('plans.3.members', null)
            ->where('plans.3.clients', null)
        );
});

it('shows the billing link and upgrade URL only to the billing owner', function () {
    $coOwner = memberOf($this->workspace, WorkspaceRole::Owner);

    $this->actingAs($this->owner)->get('/workspace/settings')
        ->assertInertia(fn (Assert $page) => $page
            ->where('currentWorkspace.can.manageBilling', true)
            ->where('plan.upgrade_url', '/billing'));

    $this->actingAs($coOwner)->get('/workspace/settings')
        ->assertInertia(fn (Assert $page) => $page
            ->where('currentWorkspace.can.manageBilling', false)
            ->where('plan.upgrade_url', null));
});

it('refuses the billing page, checkout and portal to everyone but the billing owner', function (WorkspaceRole $role) {
    $member = memberOf($this->workspace, $role);

    $this->actingAs($member)->get('/billing')->assertForbidden();
    $this->actingAs($member)->post('/billing/checkout', ['plan' => 'pro', 'interval' => 'monthly'])->assertForbidden();
    $this->actingAs($member)->post('/billing/portal')->assertForbidden();

    expect($this->gateway->checkouts)->toBe([])->and($this->gateway->portals)->toBe([]);
})->with([
    'another owner' => WorkspaceRole::Owner,
    'admin' => WorkspaceRole::Admin,
    'editor' => WorkspaceRole::Editor,
    'approver' => WorkspaceRole::Approver,
    'client' => WorkspaceRole::Client,
]);

it('sends a new subscriber to Stripe Checkout for the chosen price', function () {
    $this->actingAs($this->owner)
        ->post('/billing/checkout', ['plan' => 'pro', 'interval' => 'yearly'])
        ->assertRedirect('https://checkout.stripe.com/c/pay/cs_test_fake_'.$this->workspace->id.'_price_pro_yearly');

    expect($this->gateway->checkouts)->toHaveCount(1)
        ->and($this->gateway->checkouts[0])->toMatchArray([
            'workspace_id' => $this->workspace->id,
            'price' => 'price_pro_yearly',
            'success_url' => route('billing.show', ['checkout' => 'success']),
        ]);

    // The plan changes only when the webhook arrives.
    expect($this->workspace->fresh()->plan)->toBe('free');
});

it('answers an Inertia request with an external redirect (409 + location)', function () {
    $this->actingAs($this->owner)
        ->withHeaders(['X-Inertia' => 'true'])
        ->post('/billing/checkout', ['plan' => 'starter', 'interval' => 'monthly'])
        ->assertStatus(409)
        ->assertHeader('X-Inertia-Location', 'https://checkout.stripe.com/c/pay/cs_test_fake_'.$this->workspace->id.'_price_starter_monthly');
});

it('validates the plan and interval', function () {
    $this->actingAs($this->owner)->post('/billing/checkout', ['plan' => 'free', 'interval' => 'monthly'])->assertSessionHasErrors('plan');
    $this->actingAs($this->owner)->post('/billing/checkout', ['plan' => 'gold', 'interval' => 'monthly'])->assertSessionHasErrors('plan');
    $this->actingAs($this->owner)->post('/billing/checkout', ['plan' => 'pro', 'interval' => 'weekly'])->assertSessionHasErrors('interval');

    config(['billing.prices.agency.yearly' => null]);
    $this->actingAs($this->owner)->postJson('/billing/checkout', ['plan' => 'agency', 'interval' => 'yearly'])
        ->assertUnprocessable()
        ->assertJsonPath('errors.plan.0', 'This plan is not available yet.');

    expect($this->gateway->checkouts)->toBe([]);
});

it('changes an existing subscription in the Customer Portal instead of a second Checkout', function () {
    $workspace = subscribeVia(billingCustomer($this->workspace), 'price_starter_monthly');

    $this->actingAs($this->owner)
        ->post('/billing/checkout', ['plan' => 'agency', 'interval' => 'monthly'])
        ->assertRedirect('https://billing.stripe.com/p/session/test_fake_'.$workspace->id.'?flow=subscription_update_confirm&price=price_agency_monthly');

    $this->actingAs($this->owner)
        ->postJson('/billing/checkout', ['plan' => 'starter', 'interval' => 'monthly'])
        ->assertUnprocessable()
        ->assertJsonPath('errors.plan.0', 'You are already on this plan.');

    expect($this->gateway->checkouts)->toBe([])
        ->and($this->gateway->portals[0]['change_to_price'])->toBe('price_agency_monthly');

    $this->actingAs($this->owner)->get('/billing')
        ->assertInertia(fn (Assert $page) => $page
            ->where('billing.plan', 'starter')
            ->where('billing.status', 'active')
            ->where('billing.interval', 'monthly')
            ->where('billing.has_subscription', true)
            ->where('billing.has_customer', true));
});

it('opens the Customer Portal for cards, cancelling and invoices', function () {
    billingCustomer($this->workspace);

    $this->actingAs($this->owner)->post('/billing/portal')
        ->assertRedirect('https://billing.stripe.com/p/session/test_fake_'.$this->workspace->id);

    expect($this->gateway->portals[0])->toMatchArray([
        'workspace_id' => $this->workspace->id,
        'return_url' => route('billing.show'),
        'change_to_price' => null,
    ]);
});

it('shows the trial and the grace period', function () {
    $owner = User::factory()->create();
    $trial = Workspace::createFor($owner, 'Trial');

    $this->actingAs($owner)->get('/billing')
        ->assertInertia(fn (Assert $page) => $page
            ->where('billing.plan', 'pro')
            ->where('billing.status', 'trial')
            ->where('billing.trial_ends_at', $trial->fresh()->trial_ends_at->toIso8601String()));

    $workspace = subscribeVia(billingCustomer($this->workspace), 'price_pro_monthly');
    postStripeEvent(stripeEvent('invoice.payment_failed', stripeInvoice($workspace)))->assertOk();

    $this->actingAs($this->owner)->get('/billing')
        ->assertInertia(fn (Assert $page) => $page
            ->where('billing.plan', 'pro')
            ->where('billing.status', 'grace')
            ->where('billing.grace_ends_at', $workspace->fresh()->billing_grace_ends_at->toIso8601String()));
});

it('always bills the current workspace: an owner of two workspaces upgrades only the one they are in', function () {
    [$other] = teamWorkspace('free');
    $other->forceFill(['owner_id' => $this->owner->id])->save();
    $other->addMember($this->owner, WorkspaceRole::Owner);

    $this->owner->switchWorkspace($other);
    $this->actingAs($this->owner)->post('/billing/checkout', ['plan' => 'pro', 'interval' => 'monthly'])->assertRedirect();

    expect($this->gateway->checkouts[0]['workspace_id'])->toBe($other->id);
});

it("refuses another workspace's billing owner", function () {
    [$foreign, $foreignOwner] = teamWorkspace('agency');
    // Not a member: they can't switch in, and the current workspace stays their own.
    $this->actingAs($foreignOwner)->get('/billing')
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page->where('billing.plan', 'agency'));

    $this->actingAs($foreignOwner)->put('/current-workspace', ['workspace_id' => $this->workspace->id]);
    expect($foreignOwner->fresh()->current_workspace_id)->toBe($foreign->id);

    // A billing owner who is only an editor elsewhere can't open that workspace's billing.
    $this->workspace->addMember($foreignOwner, WorkspaceRole::Editor);
    $foreignOwner->switchWorkspace($this->workspace);
    $this->actingAs($foreignOwner)->get('/billing')->assertForbidden();
    $this->actingAs($foreignOwner)->post('/billing/checkout', ['plan' => 'pro', 'interval' => 'monthly'])->assertForbidden();
});

it('sends guests to log in', function () {
    $this->get('/billing')->assertRedirect('/login');
    $this->post('/billing/checkout', ['plan' => 'pro', 'interval' => 'monthly'])->assertRedirect('/login');
});
