<?php

use App\Enums\WorkspaceRole;
use App\Models\User;
use App\Models\Workspace;
use App\Notifications\BillingNotification;
use App\Notifications\Channels\WorkspaceDatabaseChannel;
use Illuminate\Support\Facades\Notification;

describe('failed payments', function () {
    beforeEach(function () {
        Notification::fake();
        [$workspace, $this->owner] = teamWorkspace('free');
        $this->workspace = subscribeVia(billingCustomer($workspace), 'price_pro_monthly');
    });

    it('keeps the plan through the grace period, then drops to free and tells the owner', function () {
        postStripeEvent(stripeEvent('invoice.payment_failed', stripeInvoice($this->workspace)))->assertOk();

        $workspace = $this->workspace->fresh();
        expect($workspace->plan)->toBe('pro')
            ->and($workspace->payment_failed_at)->not->toBeNull()
            ->and($workspace->billing_grace_ends_at->toDateString())->toBe(now()->addDays(7)->toDateString());

        Notification::assertSentTo($this->owner, BillingNotification::class, function (BillingNotification $n, array $channels) {
            return $n->kind === BillingNotification::PAYMENT_FAILED
                && in_array('mail', $channels, true)
                && in_array(WorkspaceDatabaseChannel::class, $channels, true);
        });

        // Stripe also marks the subscription past due: the plan still stays.
        postStripeEvent(stripeEvent('customer.subscription.updated', stripeSubscription($workspace, 'price_pro_monthly', 'past_due')))->assertOk();

        $this->travel(6)->days();
        $this->artisan('billing:expire-grace')->assertSuccessful();
        expect($workspace->fresh()->plan)->toBe('pro');

        $this->travel(2)->days();
        $this->artisan('billing:expire-grace')->assertSuccessful();
        expect($workspace->fresh()->plan)->toBe('free');

        Notification::assertSentTo($this->owner, BillingNotification::class, fn ($n) => $n->kind === BillingNotification::DOWNGRADED);
        // Billing owner only: exactly payment failed + downgraded.
        Notification::assertSentToTimes($this->owner, BillingNotification::class, 2);

        // Running again changes nothing and sends nothing.
        $this->artisan('billing:expire-grace')->assertSuccessful();
        Notification::assertSentToTimes($this->owner, BillingNotification::class, 2);
    });

    it('drops to free after the grace period even if the subscription still reads active', function () {
        postStripeEvent(stripeEvent('invoice.payment_failed', stripeInvoice($this->workspace)))->assertOk();

        $this->travel(8)->days();
        $this->artisan('billing:expire-grace')->assertSuccessful();

        expect($this->workspace->fresh()->plan)->toBe('free');
    });

    it('clears the grace period when the payment goes through', function () {
        postStripeEvent(stripeEvent('invoice.payment_failed', stripeInvoice($this->workspace)))->assertOk();
        $this->travel(3)->days();

        postStripeEvent(stripeEvent('invoice.paid', stripeInvoice($this->workspace)))->assertOk();

        $workspace = $this->workspace->fresh();
        expect($workspace->plan)->toBe('pro')
            ->and($workspace->payment_failed_at)->toBeNull()
            ->and($workspace->billing_grace_ends_at)->toBeNull();

        $this->travel(10)->days();
        $this->artisan('billing:expire-grace')->assertSuccessful();
        expect($workspace->fresh()->plan)->toBe('pro');
    });

    it('brings the plan back when Stripe collects after the drop to free', function () {
        postStripeEvent(stripeEvent('invoice.payment_failed', stripeInvoice($this->workspace)))->assertOk();
        $this->travel(8)->days();
        $this->artisan('billing:expire-grace');
        expect($this->workspace->fresh()->plan)->toBe('free');

        postStripeEvent(stripeEvent('invoice.paid', stripeInvoice($this->workspace)))->assertOk();
        postStripeEvent(stripeEvent('customer.subscription.updated', stripeSubscription($this->workspace, 'price_pro_monthly')))->assertOk();

        expect($this->workspace->fresh()->plan)->toBe('pro');
    });

    it('starts the grace period from a past_due status too, and only once', function () {
        postStripeEvent(stripeEvent('customer.subscription.updated', stripeSubscription($this->workspace, 'price_pro_monthly', 'past_due')))->assertOk();
        postStripeEvent(stripeEvent('invoice.payment_failed', stripeInvoice($this->workspace)))->assertOk();

        expect($this->workspace->fresh()->plan)->toBe('pro')
            ->and($this->workspace->fresh()->billing_grace_ends_at)->not->toBeNull();
        Notification::assertSentToTimes($this->owner, BillingNotification::class, 1);
    });

    it('uses the configured grace period', function () {
        config(['billing.grace_days' => 2]);

        postStripeEvent(stripeEvent('invoice.payment_failed', stripeInvoice($this->workspace)))->assertOk();
        $this->travel(3)->days();
        $this->artisan('billing:expire-grace');

        expect($this->workspace->fresh()->plan)->toBe('free');
    });
});

it('always emails the billing owner about a failed payment, whatever their stored preferences', function () {
    [$workspace, $owner] = teamWorkspace('free');
    $owner->forceFill(['notification_preferences' => ['email' => ['billing' => false]]])->save();
    $workspace = subscribeVia(billingCustomer($workspace), 'price_pro_monthly');

    Notification::fake();
    postStripeEvent(stripeEvent('invoice.payment_failed', stripeInvoice($workspace)))->assertOk();

    Notification::assertSentTo($owner, BillingNotification::class, fn ($n, array $channels) => in_array('mail', $channels, true));
});

it('sends billing notifications to the billing owner only, not other owners or admins', function () {
    [$workspace, $owner] = teamWorkspace('free');
    $coOwner = memberOf($workspace, WorkspaceRole::Owner);
    $admin = memberOf($workspace, WorkspaceRole::Admin);
    $workspace = subscribeVia(billingCustomer($workspace), 'price_pro_monthly');

    postStripeEvent(stripeEvent('invoice.payment_failed', stripeInvoice($workspace)))->assertOk();

    expect($owner->notifications()->count())->toBe(1)
        ->and($coOwner->notifications()->count())->toBe(0)
        ->and($admin->notifications()->count())->toBe(0)
        ->and($owner->notifications()->first()->data['type'])->toBe('billing')
        ->and($owner->notifications()->first()->data['url'])->toBe('/billing');
});

describe('the card-free trial', function () {
    beforeEach(fn () => Notification::fake());

    it('gives a new user 14 days of Pro on their first workspace, once', function () {
        $this->post('/register', [
            'name' => 'Trial User',
            'email' => 'trial@example.com',
            'password' => 'password',
            'password_confirmation' => 'password',
        ])->assertRedirect();

        $user = User::query()->where('email', 'trial@example.com')->sole();
        $first = Workspace::query()->where('owner_id', $user->id)->sole();

        expect($first->plan)->toBe('pro')
            ->and($first->trial_ends_at->toDateString())->toBe(now()->addDays(14)->toDateString())
            ->and($user->fresh()->trial_used_at)->not->toBeNull();

        // A second workspace: no trial.
        $user->markEmailAsVerified();
        $this->actingAs($user)->post('/workspaces', ['name' => 'Second'])->assertRedirect();
        $second = Workspace::query()->where('name', 'Second')->sole();
        expect($second->plan)->toBe('free')->and($second->trial_ends_at)->toBeNull();

        // Deleting the first and creating another: still no second trial.
        $first->delete();
        $third = Workspace::createFor($user->fresh(), 'Third');
        expect($third->plan)->toBe('free');
    });

    it('reminds the owner before the end, then moves the workspace to free', function () {
        $owner = User::factory()->create();
        $workspace = Workspace::createFor($owner, 'Trial Co');
        expect($workspace->fresh()->plan)->toBe('pro');

        $this->travel(10)->days();
        $this->artisan('billing:expire-trials')->assertSuccessful();
        Notification::assertNothingSentTo($owner);

        $this->travel(2)->days();
        $this->artisan('billing:expire-trials')->assertSuccessful();
        $this->artisan('billing:expire-trials')->assertSuccessful();
        Notification::assertSentToTimes($owner, BillingNotification::class, 1);
        Notification::assertSentTo($owner, BillingNotification::class, fn ($n) => $n->kind === BillingNotification::TRIAL_ENDING);
        expect($workspace->fresh()->plan)->toBe('pro');

        $this->travel(3)->days();
        $this->artisan('billing:expire-trials')->assertSuccessful();

        expect($workspace->fresh()->plan)->toBe('free');
        Notification::assertSentTo($owner, BillingNotification::class, fn ($n) => $n->kind === BillingNotification::DOWNGRADED);
    });

    it('ends the trial early, keeping the paid plan, when the owner subscribes', function () {
        $owner = User::factory()->create();
        $workspace = billingCustomer(Workspace::createFor($owner, 'Trial Co'));

        $workspace = subscribeVia($workspace, 'price_starter_yearly');
        expect($workspace->plan)->toBe('starter')->and($workspace->trial_ends_at)->toBeNull();

        $this->travel(20)->days();
        $this->artisan('billing:expire-trials')->assertSuccessful();

        expect($workspace->fresh()->plan)->toBe('starter');
        Notification::assertNotSentTo($owner, BillingNotification::class, fn ($n) => $n->kind === BillingNotification::TRIAL_ENDING);
    });

    it('can be turned off in config', function () {
        config(['billing.trial.days' => 0]);

        $workspace = Workspace::createFor(User::factory()->create(), 'No Trial');

        expect($workspace->fresh()->plan)->toBe('free')->and($workspace->trial_ends_at)->toBeNull();
    });
});
