<?php

use App\Enums\WorkspaceRole;
use App\Models\User;
use App\Notifications\BillingNotification;
use App\Notifications\OwnershipTransferredNotification;
use App\Services\Billing\FakeBillingGateway;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\Notification;
use Inertia\Testing\AssertableInertia as Assert;

beforeEach(function () {
    [$workspace, $this->owner] = teamWorkspace('pro');
    $this->workspace = subscribeVia(billingCustomer($workspace), 'price_pro_monthly');
    $this->owner->switchWorkspace($this->workspace);
    $this->admin = memberOf($this->workspace, WorkspaceRole::Admin);

    $this->billing = app(FakeBillingGateway::class);
    $this->billing->attachPaymentMethod($this->workspace->stripe_id, 'pm_old_owner_card');
    $this->billing->renewals[$this->workspace->stripe_id] = CarbonImmutable::parse('2027-01-10 09:00:00');
});

function transferTo($test, $user, array $data = [])
{
    return $test->actingAs($test->owner)->from('/workspace/settings')
        ->post(route('workspace.transfer'), ['user_id' => $user->id, 'password' => 'password', ...$data]);
}

it('hands the workspace to an admin and detaches the old card', function () {
    Notification::fake();

    transferTo($this, $this->admin)->assertRedirect(route('workspace-settings.edit'))->assertSessionHasNoErrors();

    $workspace = $this->workspace->fresh();

    expect($workspace->owner_id)->toBe($this->admin->id)
        ->and($this->admin->roleIn($workspace))->toBe(WorkspaceRole::Owner)
        // The previous owner stays a member (owner role) until they leave.
        ->and($this->owner->roleIn($workspace))->toBe(WorkspaceRole::Owner)
        // Their card is gone from the Stripe customer.
        ->and($this->billing->paymentMethods[$workspace->stripe_id])->toBe([])
        // Stripe's customer now mails the new owner (the customer is the
        // workspace, so its name stays the workspace name on invoices).
        ->and($this->billing->customers[$workspace->stripe_id])->toBe(['email' => $this->admin->email, 'name' => $workspace->name])
        ->and($workspace->payment_method_due_at->toIso8601String())->toBe('2027-01-10T09:00:00+00:00');

    Notification::assertSentTo($this->admin, BillingNotification::class, fn ($n) => $n->kind === BillingNotification::OWNERSHIP_RECEIVED
        && $n->date === '2027-01-10T09:00:00+00:00');
    Notification::assertSentTo($this->owner, OwnershipTransferredNotification::class);
});

it('tells the new owner the date in the mail', function () {
    transferTo($this, $this->admin);

    $notification = $this->admin->notifications()->latest()->first();
    $mail = (new BillingNotification($this->workspace->id, $this->workspace->name, BillingNotification::OWNERSHIP_RECEIVED, '2027-01-10T09:00:00+00:00'))->toMail($this->admin);

    expect($notification->data['kind'] ?? $notification->data['type'] ?? null)->not->toBeNull()
        ->and(implode(' ', $mail->introLines))->toContain('Jan 10, 2027');
});

it('shows the new owner a billing banner until a card is added', function (Closure $addCard) {
    transferTo($this, $this->admin);
    $this->admin->switchWorkspace($this->workspace);

    $this->actingAs($this->admin)->get(route('billing.show'))
        ->assertInertia(fn (Assert $page) => $page->where('billing.payment_method_due_at', '2027-01-10T09:00:00+00:00'));

    $addCard($this->workspace->fresh());

    expect($this->workspace->fresh()->payment_method_due_at)->toBeNull();
})->with([
    'payment_method.attached' => [fn ($w) => postStripeEvent(stripeEvent('payment_method.attached', ['id' => 'pm_new', 'object' => 'payment_method', 'customer' => $w->stripe_id]))->assertOk()],
    'customer.updated default' => [fn ($w) => postStripeEvent(stripeEvent('customer.updated', ['id' => $w->stripe_id, 'object' => 'customer', 'invoice_settings' => ['default_payment_method' => 'pm_new']]))->assertOk()],
    'invoice.paid' => [fn ($w) => postStripeEvent(stripeEvent('invoice.paid', stripeInvoice($w)))->assertOk()],
]);

it('keeps the banner on a customer update without a card', function () {
    transferTo($this, $this->admin);

    postStripeEvent(stripeEvent('customer.updated', ['id' => $this->workspace->stripe_id, 'object' => 'customer', 'invoice_settings' => ['default_payment_method' => null]]))->assertOk();

    expect($this->workspace->fresh()->payment_method_due_at)->not->toBeNull();
});

it('transfers a workspace without a Stripe customer without touching Stripe', function () {
    [$free, $owner] = teamWorkspace('free');
    $owner->switchWorkspace($free);
    $admin = memberOf($free, WorkspaceRole::Admin);

    $this->actingAs($owner)->post(route('workspace.transfer'), ['user_id' => $admin->id, 'password' => 'password'])->assertSessionHasNoErrors();

    expect($free->fresh()->owner_id)->toBe($admin->id)
        ->and($free->fresh()->payment_method_due_at)->toBeNull()
        ->and($this->billing->customers)->toBe([]);
});

it('only hands ownership to an owner or admin of the workspace', function () {
    $editor = memberOf($this->workspace, WorkspaceRole::Editor);
    $stranger = User::factory()->create();

    transferTo($this, $editor)->assertSessionHasErrors('user_id');
    transferTo($this, $stranger)->assertSessionHasErrors('user_id');
    transferTo($this, $this->owner)->assertSessionHasErrors('user_id');
    transferTo($this, $this->admin, ['password' => 'wrong'])->assertSessionHasErrors('password');

    expect($this->workspace->fresh()->owner_id)->toBe($this->owner->id)
        ->and($this->billing->paymentMethods[$this->workspace->stripe_id])->toBe(['pm_old_owner_card']);
});

it('lets only the billing owner transfer', function () {
    $this->actingAs($this->admin)->post(route('workspace.transfer'), ['user_id' => $this->admin->id, 'password' => 'password'])
        ->assertForbidden();
});
