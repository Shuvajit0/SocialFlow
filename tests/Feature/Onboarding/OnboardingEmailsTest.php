<?php

use App\Enums\NotificationType;
use App\Http\Controllers\EmailUnsubscribeController;
use App\Models\User;
use App\Models\Workspace;
use App\Notifications\TipsNotification;
use App\Notifications\WelcomeNotification;
use App\Services\Onboarding\TipsEmails;
use App\Support\NotificationPreferences;
use Illuminate\Auth\Events\Registered;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Notification;

/**
 * A user who signed up `$daysAgo` days ago, with the card-free trial on
 * their first workspace.
 *
 * @return array{0: User, 1: Workspace}
 */
function trialUser(int $daysAgo = 3, array $attributes = []): array
{
    $user = User::factory()->create($attributes);
    $workspace = Workspace::createFor($user, 'Acme');
    User::query()->whereKey($user->id)->update(['trial_used_at' => now()->subDays($daysAgo)]);

    return [$user->fresh(), $workspace->fresh()];
}

/*
|--------------------------------------------------------------------------
| Welcome email
|--------------------------------------------------------------------------
*/

it('sends one welcome email with the getting-started link on sign-up', function () {
    Notification::fake();

    $this->post(route('register.store'), [
        'name' => 'Rina Das',
        'email' => 'rina@example.com',
        'password' => 'password',
        'password_confirmation' => 'password',
    ])->assertRedirect();

    $user = User::where('email', 'rina@example.com')->firstOrFail();

    Notification::assertSentToTimes($user, WelcomeNotification::class, 1);
    Notification::assertSentTo($user, WelcomeNotification::class, function (WelcomeNotification $n) use ($user) {
        $mail = $n->toMail($user);

        return $n->trialPlan === config('billing.trial.plan')
            && $n->trialDays === config('billing.trial.days')
            && $mail->actionUrl === route('dashboard')
            && str_contains(implode(' ', $mail->introLines), (string) config('billing.trial.days').' days');
    });
    expect($user->welcome_sent_at)->not->toBeNull();
});

it('never sends the welcome email twice', function () {
    Notification::fake();
    [$user] = trialUser(0);

    event(new Registered($user));
    event(new Registered($user));
    event(new Registered($user->fresh()));

    Notification::assertSentToTimes($user, WelcomeNotification::class, 1);
});

it('skips the welcome email for users from before it shipped', function () {
    Notification::fake();
    [$user] = trialUser(0);
    $user->forceFill(['welcome_sent_at' => now()->subYear()])->save();

    event(new Registered($user));

    Notification::assertNothingSentTo($user);
});

/*
|--------------------------------------------------------------------------
| Tips email (day 3 of the trial)
|--------------------------------------------------------------------------
*/

it('sends the tips email once, on day 3 of the trial', function () {
    Notification::fake();
    [$user, $workspace] = trialUser(3);
    channelIn($workspace);

    expect(app(TipsEmails::class)->sendDue())->toBe(1);

    Notification::assertSentTo($user, TipsNotification::class, fn (TipsNotification $n) => $n->workspaceName === 'Acme'
        && $n->remaining === ['workspace', 'brand', 'post', 'invite']
        && $n->trialEndsAt === $workspace->trial_ends_at->toIso8601String());

    // Later runs (the command is hourly) send nothing more.
    expect(app(TipsEmails::class)->sendDue())->toBe(0);
    $this->artisan('onboarding:send-tips')->assertSuccessful();
    $this->travel(2)->days();
    $this->artisan('onboarding:send-tips')->assertSuccessful();

    Notification::assertSentToTimes($user, TipsNotification::class, 1);
    expect($user->fresh()->tips_sent_at)->not->toBeNull();
});

it('waits until day 3', function () {
    Notification::fake();
    [$user] = trialUser(2);

    $this->artisan('onboarding:send-tips')->assertSuccessful();

    Notification::assertNothingSent();
    expect($user->fresh()->tips_sent_at)->toBeNull();
});

it('sends nothing once the trial has ended', function () {
    Notification::fake();
    [$user, $workspace] = trialUser(10);
    $workspace->forceFill(['trial_ends_at' => now()->subMinute()])->save();

    $this->artisan('onboarding:send-tips')->assertSuccessful();

    Notification::assertNothingSent();
});

it('sends nothing to unverified or suspended users', function () {
    Notification::fake();
    trialUser(3, ['email_verified_at' => null]);
    trialUser(3, ['suspended_at' => now()]);

    $this->artisan('onboarding:send-tips')->assertSuccessful();

    Notification::assertNothingSent();
});

it('respects the tips preference and does not retry later', function () {
    Notification::fake();
    [$user] = trialUser(3);
    NotificationPreferences::saveEmail($user, [...NotificationPreferences::emailFor($user), NotificationType::Tips->value => false]);

    $this->artisan('onboarding:send-tips')->assertSuccessful();

    Notification::assertNothingSent();
    expect($user->fresh()->tips_sent_at)->not->toBeNull();

    // Turning it back on later does not bring it back: it is a one-off.
    NotificationPreferences::saveEmail($user, [...NotificationPreferences::emailFor($user), NotificationType::Tips->value => true]);
    $this->artisan('onboarding:send-tips')->assertSuccessful();
    Notification::assertNothingSent();
});

it('lists tips on the notification settings page', function () {
    [$user] = trialUser(0);

    $this->actingAs($user)->get('/settings/notifications')
        ->assertOk()
        ->assertSee(NotificationType::Tips->value);

    expect(NotificationType::Tips->configurable())->toBeTrue()
        ->and(NotificationPreferences::wantsEmail($user, NotificationType::Tips))->toBeTrue();
});

it('carries an unsubscribe link and the one-click headers', function () {
    [$user] = trialUser(3);

    app(TipsEmails::class)->sendDue();

    $messages = Mail::mailer('array')->getSymfonyTransport()->messages();
    expect($messages)->toHaveCount(1);

    $email = $messages[0]->getOriginalMessage();
    $html = $email->getHtmlBody();

    expect($email->getHeaders()->get('List-Unsubscribe-Post')->getBodyAsString())->toBe('List-Unsubscribe=One-Click')
        ->and($email->getHeaders()->get('List-Unsubscribe')->getBodyAsString())->toContain('/email/unsubscribe/'.$user->id.'/tips')
        ->and($html)->toContain('Unsubscribe')
        ->and($html)->toContain('/settings/notifications')
        ->and($html)->toContain(htmlspecialchars('/email/unsubscribe/'.$user->id.'/tips?'));
});

/*
|--------------------------------------------------------------------------
| Unsubscribe
|--------------------------------------------------------------------------
*/

it('unsubscribes from tips with the signed link', function () {
    [$user] = trialUser(0);

    $this->get(EmailUnsubscribeController::url($user->id, NotificationType::Tips))
        ->assertOk()
        ->assertSee('Stop these emails?');

    // The page's button posts the one-click URL (no session, no CSRF token).
    $this->post(EmailUnsubscribeController::oneClickUrl($user->id, NotificationType::Tips))
        ->assertOk()
        ->assertSee('unsubscribed');

    expect(NotificationPreferences::wantsEmail($user->fresh(), NotificationType::Tips))->toBeFalse()
        ->and(NotificationPreferences::wantsEmail($user->fresh(), NotificationType::ApprovalRequested))->toBe(NotificationType::ApprovalRequested->defaultEmail());

    $this->get(EmailUnsubscribeController::url($user->id, NotificationType::Tips))->assertSee('unsubscribed');
});

it('refuses an unsigned or tampered unsubscribe link', function () {
    [$user] = trialUser(0);
    [$other] = trialUser(0);

    $this->get("/email/unsubscribe/{$user->id}/tips")->assertForbidden();
    $this->post("/email/unsubscribe/{$user->id}/tips")->assertForbidden();

    $tampered = str_replace("/{$user->id}/", "/{$other->id}/", EmailUnsubscribeController::oneClickUrl($user->id, NotificationType::Tips));
    $this->post($tampered)->assertForbidden();

    expect(NotificationPreferences::wantsEmail($user->fresh(), NotificationType::Tips))->toBeTrue()
        ->and(NotificationPreferences::wantsEmail($other->fresh(), NotificationType::Tips))->toBeTrue();
});

it('does not unsubscribe from emails that are not optional', function () {
    [$user] = trialUser(0);
    $type = collect(NotificationType::cases())->first(fn (NotificationType $t) => ! $t->configurable());

    if ($type === null) {
        $this->markTestSkipped('Every notification type is configurable.');
    }

    $this->get(EmailUnsubscribeController::url($user->id, $type))->assertNotFound();
});
