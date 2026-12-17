<?php

use App\Models\User;
use App\Models\Workspace;
use App\Notifications\BillingNotification;
use App\Services\Billing\BillingSync;
use Illuminate\Support\Facades\Notification;

beforeEach(function () {
    Notification::fake();
    $this->admin = superAdmin();
});

function overridePlan(Workspace $workspace, string $plan, int $days): void
{
    test()->actingAs(test()->admin)->post(route('admin.workspaces.plan-override', $workspace), [
        'reason' => 'Comp for the beta partner',
        'plan' => $plan,
        'ends_at' => now()->addDays($days)->toDateString(),
    ])->assertRedirect();
}

it('applies the override at once, limits and AI credits included', function () {
    [$workspace] = teamWorkspace('free');

    overridePlan($workspace, 'pro', 10);

    $workspace = $workspace->fresh();
    expect($workspace->plan)->toBe('pro')
        ->and($workspace->plan_override)->toBe('pro')
        ->and($workspace->plan_override_ends_at->toDateString())->toBe(now()->addDays(10)->toDateString())
        ->and(aiBalance($workspace)->text_credits_limit)->toBe(config('plans.plans.pro.ai.text_credits'));

    expect(auditRows('workspace.plan_override')->sole()->metadata)->toMatchArray(['from' => 'free', 'plan' => 'pro']);
});

it('returns to free when it ends', function () {
    [$workspace] = teamWorkspace('free');
    overridePlan($workspace, 'agency', 3);

    $this->travel(2)->days();
    $this->artisan('admin:expire-plan-overrides')->assertSuccessful();
    expect($workspace->fresh()->plan)->toBe('agency');

    $this->travel(2)->days();
    $this->artisan('admin:expire-plan-overrides')->assertSuccessful();

    $workspace = $workspace->fresh();
    expect($workspace->plan)->toBe('free')
        ->and($workspace->plan_override)->toBeNull()
        ->and($workspace->plan_override_ends_at)->toBeNull()
        ->and(aiBalance($workspace)->text_credits_limit)->toBe(config('plans.plans.free.ai.text_credits'));

    // The owner hears about the drop like any downgrade.
    Notification::assertSentTo($workspace->owner, BillingNotification::class, fn ($n) => $n->kind === BillingNotification::DOWNGRADED);
});

it('returns to a plan that was set by hand', function () {
    [$workspace] = teamWorkspace('starter');
    overridePlan($workspace, 'agency', 5);
    expect($workspace->fresh()->plan_before_override)->toBe('starter');

    $this->travel(6)->days();
    $this->artisan('admin:expire-plan-overrides')->assertSuccessful();

    $workspace = $workspace->fresh();
    expect($workspace->plan)->toBe('starter')
        ->and($workspace->plan_before_override)->toBeNull();

    // A later billing event no longer remembers it.
    app(BillingSync::class)->apply($workspace);
    expect($workspace->fresh()->plan)->toBe('free');
});

it('returns to the trial plan while the trial is still running', function () {
    $owner = User::factory()->create();
    $workspace = Workspace::createFor($owner, 'Trial Co');
    expect($workspace->fresh()->plan)->toBe('pro');

    overridePlan($workspace, 'agency', 5);
    expect($workspace->fresh()->plan_before_override)->toBeNull();

    $this->travel(6)->days();
    $this->artisan('admin:expire-plan-overrides');
    expect($workspace->fresh()->plan)->toBe('pro');

    // And to free once the trial is over too.
    $this->travel(10)->days();
    $this->artisan('billing:expire-trials');
    expect($workspace->fresh()->plan)->toBe('free');
});

it('wins over Stripe while it runs, then returns to the subscription plan', function () {
    [$workspace] = teamWorkspace('free');
    $workspace = subscribeVia(billingCustomer($workspace), 'price_starter_monthly');
    expect($workspace->plan)->toBe('starter');

    overridePlan($workspace, 'agency', 5);
    expect($workspace->fresh()->plan)->toBe('agency');

    // A webhook while the override runs does not undo it.
    postStripeEvent(stripeEvent('customer.subscription.updated', stripeSubscription($workspace, 'price_pro_monthly')))->assertOk();
    expect($workspace->fresh()->plan)->toBe('agency');

    $this->travel(6)->days();
    $this->artisan('admin:expire-plan-overrides');
    expect($workspace->fresh()->plan)->toBe('pro');
});

it('ends early on request', function () {
    [$workspace] = teamWorkspace('free');
    overridePlan($workspace, 'pro', 30);

    $this->actingAs($this->admin)->delete(route('admin.workspaces.plan-override.clear', $workspace), ['reason' => 'Partner deal ended'])->assertRedirect();

    expect($workspace->fresh()->plan)->toBe('free')
        ->and($workspace->fresh()->plan_override)->toBeNull();
});

it('keeps the original fallback when an override is replaced', function () {
    [$workspace] = teamWorkspace('starter');
    overridePlan($workspace, 'pro', 5);
    overridePlan($workspace, 'agency', 10);

    expect($workspace->fresh()->plan_before_override)->toBe('starter');

    $this->travel(11)->days();
    $this->artisan('admin:expire-plan-overrides');
    expect($workspace->fresh()->plan)->toBe('starter');
});

it('validates the plan and the end date', function () {
    [$workspace] = teamWorkspace('free');

    $this->actingAs($this->admin)->postJson(route('admin.workspaces.plan-override', $workspace), [
        'reason' => 'Comp', 'plan' => 'platinum', 'ends_at' => now()->addDay()->toDateString(),
    ])->assertStatus(422)->assertJsonValidationErrors('plan');

    $this->actingAs($this->admin)->postJson(route('admin.workspaces.plan-override', $workspace), [
        'reason' => 'Comp for partner', 'plan' => 'pro', 'ends_at' => now()->subDay()->toDateString(),
    ])->assertStatus(422)->assertJsonValidationErrors('ends_at');

    expect($workspace->fresh()->plan)->toBe('free');
});
