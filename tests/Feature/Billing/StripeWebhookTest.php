<?php

use App\Enums\WorkspaceRole;
use App\Models\Workspace;
use App\Notifications\BillingNotification;
use App\Services\Ai\AiCredits;
use App\Services\Plans\PlanLimits;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Notification;
use Laravel\Cashier\Subscription;

beforeEach(function () {
    Notification::fake();
    [$workspace, $this->owner] = teamWorkspace('free');
    $this->workspace = billingCustomer($workspace);
});

it('refuses a webhook with a bad or missing signature with 400 and changes nothing', function () {
    $event = stripeEvent('customer.subscription.created', stripeSubscription($this->workspace, 'price_pro_monthly'));

    postStripeEvent($event, 't='.now()->getTimestamp().',v1=deadbeef')->assertStatus(400);
    postStripeEvent($event, '')->assertStatus(400);

    // Signed with another secret.
    $body = json_encode($event);
    $ts = now()->getTimestamp();
    postStripeEvent($body, 't='.$ts.',v1='.hash_hmac('sha256', $ts.'.'.$body, 'whsec_wrong'))->assertStatus(400);

    // Signed correctly, then tampered with.
    $tampered = str_replace('price_pro_monthly', 'price_agency_monthly', $body);
    postStripeEvent($tampered, 't='.$ts.',v1='.hash_hmac('sha256', $ts.'.'.$body, config('cashier.webhook.secret')))->assertStatus(400);

    // Too old (replay outside the tolerance).
    $old = $ts - 3600;
    postStripeEvent($body, 't='.$old.',v1='.hash_hmac('sha256', $old.'.'.$body, config('cashier.webhook.secret')))->assertStatus(400);

    expect($this->workspace->fresh()->plan)->toBe('free')
        ->and(Subscription::count())->toBe(0)
        ->and(DB::table('stripe_webhook_events')->count())->toBe(0);
});

it('refuses every webhook when no secret is configured', function () {
    config(['cashier.webhook.secret' => 'whsec_test_secret']);
    $event = stripeEvent('customer.subscription.created', stripeSubscription($this->workspace, 'price_pro_monthly'));
    $body = json_encode($event);
    $ts = now()->getTimestamp();
    $header = 't='.$ts.',v1='.hash_hmac('sha256', $ts.'.'.$body, 'whsec_test_secret');

    config(['cashier.webhook.secret' => null]);

    postStripeEvent($body, $header)->assertStatus(400);
    expect($this->workspace->fresh()->plan)->toBe('free');
});

it('applies a subscription and its limits; the same event delivered twice applies once', function () {
    $event = stripeEvent('customer.subscription.created', stripeSubscription($this->workspace, 'price_pro_monthly'), 'evt_dup');

    postStripeEvent($event)->assertOk();
    postStripeEvent($event)->assertOk()->assertSee('Already handled');

    $workspace = $this->workspace->fresh();
    expect($workspace->plan)->toBe('pro')
        ->and(Subscription::count())->toBe(1)
        ->and(DB::table('subscription_items')->count())->toBe(1)
        ->and(DB::table('stripe_webhook_events')->where('id', 'evt_dup')->count())->toBe(1);
});

it('sends the payment failed notification once when invoice.payment_failed is delivered twice', function () {
    subscribeVia($this->workspace, 'price_pro_monthly');
    $event = stripeEvent('invoice.payment_failed', stripeInvoice($this->workspace), 'evt_fail');

    postStripeEvent($event)->assertOk();
    postStripeEvent($event)->assertOk();

    Notification::assertSentToTimes($this->owner, BillingNotification::class, 1);
    expect(DB::table('stripe_webhook_events')->where('id', 'evt_fail')->count())->toBe(1);
});

it('raises every limit at once on upgrade, AI credits included', function () {
    $credits = app(AiCredits::class);
    $limits = app(PlanLimits::class);

    $workspace = subscribeVia($this->workspace, 'price_starter_monthly');
    expect($workspace->plan)->toBe('starter')
        ->and($credits->balanceFor($workspace)->text_credits_limit)->toBe(500);

    // Spend some credits this month: the upgrade keeps them as used.
    DB::table('ai_credit_balances')->where('workspace_id', $workspace->id)->update(['text_credits_used' => 400]);

    postStripeEvent(stripeEvent('customer.subscription.updated', stripeSubscription($workspace, 'price_pro_yearly')))->assertOk();

    $workspace = $workspace->fresh();
    $balance = DB::table('ai_credit_balances')->where('workspace_id', $workspace->id)->sole();

    expect($workspace->plan)->toBe('pro')
        ->and($balance->text_credits_limit)->toBe(2000)
        ->and($balance->text_credits_used)->toBe(400)
        ->and($credits->summary($workspace)['remaining'])->toBe(1600)
        ->and($limits->maxMembers($workspace))->toBe(15)
        ->and($limits->maxClients($workspace))->toBe(10)
        ->and($limits->agentTokenBudget($workspace))->toBe(40000)
        ->and($limits->scheduledReports($workspace))->toBeTrue();
});

it('keeps data on downgrade but blocks new invitations, agent runs and scheduled reports', function () {
    $workspace = subscribeVia($this->workspace, 'price_pro_monthly');
    $editors = collect(range(1, 3))->map(fn () => memberOf($workspace, WorkspaceRole::Editor));
    $clients = collect(range(1, 2))->map(fn () => memberOf($workspace, WorkspaceRole::Client));
    $this->owner->switchWorkspace($workspace);

    postStripeEvent(stripeEvent('customer.subscription.deleted', stripeSubscription($workspace, 'price_pro_monthly', 'canceled')))->assertOk();

    $workspace = $workspace->fresh();
    expect($workspace->plan)->toBe('free')
        ->and($workspace->users()->count())->toBe(6)
        ->and($editors->every(fn ($u) => $workspace->hasMember($u)))->toBeTrue()
        ->and($clients->every(fn ($u) => $workspace->hasMember($u)))->toBeTrue();

    $this->actingAs($this->owner)
        ->postJson('/invitations', ['email' => 'new@example.com', 'role' => 'editor'])
        ->assertUnprocessable()
        ->assertJsonPath('errors.email.0', 'Your plan allows 1 member. Upgrade to invite more.');
    $this->actingAs($this->owner)
        ->postJson('/invitations', ['email' => 'client@example.com', 'role' => 'client'])
        ->assertUnprocessable();

    $this->actingAs($this->owner)
        ->putJson(route('workspace-settings.reports.update'), ['frequency' => 'weekly', 'recipient_ids' => [$this->owner->id]])
        ->assertUnprocessable()
        ->assertJsonValidationErrors('frequency');

    $this->actingAs($this->owner)
        ->post('/agent/runs', ['goal' => 'Posts about winter', 'requested_posts' => 1])
        ->assertForbidden();

    Notification::assertSentTo($this->owner, BillingNotification::class, fn ($n) => $n->kind === BillingNotification::DOWNGRADED);
});

it('keeps the plan until the period ends when cancelled at period end', function () {
    $workspace = subscribeVia($this->workspace, 'price_pro_monthly');

    postStripeEvent(stripeEvent('customer.subscription.updated', stripeSubscription($workspace, 'price_pro_monthly', extra: [
        'cancel_at_period_end' => true,
        'cancel_at' => now()->addDays(10)->getTimestamp(),
    ])))->assertOk();

    expect($workspace->fresh()->plan)->toBe('pro');
});

it('puts the workspace on free for an unknown price, tells the owner once and logs only the price ID', function () {
    Log::spy();
    $event = stripeEvent('customer.subscription.created', stripeSubscription($this->workspace, 'price_mystery'), 'evt_unknown');

    postStripeEvent($event)->assertOk();
    postStripeEvent($event)->assertOk();
    // A later update with the same unknown price: no second notification.
    postStripeEvent(stripeEvent('customer.subscription.updated', stripeSubscription($this->workspace, 'price_mystery')))->assertOk();

    expect($this->workspace->fresh()->plan)->toBe('free')
        ->and($this->workspace->fresh()->billing_unknown_price)->toBe('price_mystery');

    Notification::assertSentToTimes($this->owner, BillingNotification::class, 1);
    Notification::assertSentTo($this->owner, BillingNotification::class, fn ($n) => $n->kind === BillingNotification::UNKNOWN_PRICE);

    Log::shouldHaveReceived('warning')->withArgs(function (string $message, array $context = []) {
        $flat = json_encode($context);

        return $message === 'billing.unknown_price'
            && $context['price_id'] === 'price_mystery'
            && $context['workspace_id'] === $this->workspace->id
            && ! str_contains($flat, (string) config('cashier.webhook.secret'))
            && ! str_contains($flat, 'cus_test_')
            && ! str_contains($flat, 'evt_');
    });

    // Fixed in Stripe: a known price brings the plan back.
    postStripeEvent(stripeEvent('customer.subscription.updated', stripeSubscription($this->workspace, 'price_agency_monthly')))->assertOk();
    expect($this->workspace->fresh())
        ->plan->toBe('agency')
        ->billing_unknown_price->toBeNull();
});

it('skips a subscription event older than the last one applied', function () {
    $workspace = subscribeVia($this->workspace, 'price_pro_monthly');
    $newer = now()->getTimestamp() + 60;

    postStripeEvent(stripeEvent('customer.subscription.updated', stripeSubscription($workspace, 'price_agency_monthly'), created: $newer))->assertOk();
    // Delivered late: the older event with the old price.
    postStripeEvent(stripeEvent('customer.subscription.updated', stripeSubscription($workspace, 'price_pro_monthly'), created: $newer - 30))
        ->assertOk()
        ->assertSee('Stale event skipped');

    expect($workspace->fresh()->plan)->toBe('agency')
        ->and(Subscription::sole()->stripe_price)->toBe('price_agency_monthly');
});

it("never touches another workspace's plan", function () {
    [$other, $otherOwner] = teamWorkspace('starter');
    $other = billingCustomer($other);

    subscribeVia($this->workspace, 'price_agency_monthly');

    expect($other->fresh()->plan)->toBe('starter')
        ->and($this->workspace->fresh()->plan)->toBe('agency')
        ->and(Subscription::sole()->workspace_id)->toBe($this->workspace->id);

    // An event for an unknown customer changes nothing anywhere.
    postStripeEvent(stripeEvent('customer.subscription.created', [
        ...stripeSubscription($other, 'price_agency_monthly', id: 'sub_other'),
        'customer' => 'cus_nobody',
    ]))->assertOk();

    expect($other->fresh()->plan)->toBe('starter')
        ->and(Subscription::count())->toBe(1);
    Notification::assertNothingSentTo($otherOwner);
});

it('ignores events it does not handle, but records them', function () {
    postStripeEvent(stripeEvent('charge.refunded', ['id' => 'ch_1', 'customer' => $this->workspace->stripe_id], 'evt_other'))->assertOk();

    expect(DB::table('stripe_webhook_events')->where('id', 'evt_other')->exists())->toBeTrue()
        ->and(Workspace::find($this->workspace->id)->plan)->toBe('free');
});
