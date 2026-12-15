<?php

use App\Enums\WorkspaceRole;
use App\Models\WorkspaceInvitation;
use App\Notifications\WorkspaceInvitationNotification;
use Illuminate\Notifications\AnonymousNotifiable;
use Illuminate\Support\Facades\Notification;

beforeEach(fn () => Notification::fake());

it('lets an owner invite: stores only a hashed token and emails a signed link', function () {
    [$workspace, $owner] = teamWorkspace();

    $this->actingAs($owner)
        ->post('/invitations', ['email' => 'New.Person@Example.com', 'role' => 'editor'])
        ->assertRedirect()
        ->assertSessionHasNoErrors()
        ->assertSessionHas('inviteUrl');

    $invitation = WorkspaceInvitation::acrossWorkspaces()->sole();
    expect($invitation->workspace_id)->toBe($workspace->id)
        ->and($invitation->email)->toBe('new.person@example.com')
        ->and($invitation->role)->toBe(WorkspaceRole::Editor)
        ->and($invitation->invited_by)->toBe($owner->id)
        ->and($invitation->expires_at->between(now()->addDays(7)->subMinute(), now()->addDays(7)->addMinute()))->toBeTrue();

    $url = session('inviteUrl');
    parse_str((string) parse_url($url, PHP_URL_QUERY), $query);

    expect($query)->toHaveKeys(['token', 'signature'])
        ->and($invitation->token_hash)->not->toBe($query['token'])
        ->and($invitation->token_hash)->toBe(hash('sha256', $query['token']));

    Notification::assertSentTo(
        new AnonymousNotifiable,
        WorkspaceInvitationNotification::class,
        fn ($notification, $channels, $notifiable) => $notifiable->routes['mail'] === 'new.person@example.com'
            && $notification->url === $url,
    );
});

it('lets an admin invite, but not as owner', function () {
    [$workspace] = teamWorkspace();
    $admin = memberOf($workspace, WorkspaceRole::Admin);

    $this->actingAs($admin)->post('/invitations', ['email' => 'a@example.com', 'role' => 'approver'])
        ->assertSessionHasNoErrors();
    $this->actingAs($admin)->post('/invitations', ['email' => 'b@example.com', 'role' => 'owner'])
        ->assertForbidden();

    expect(WorkspaceInvitation::acrossWorkspaces()->pluck('email')->all())->toBe(['a@example.com']);
});

it('lets an owner invite another owner', function () {
    [, $owner] = teamWorkspace();

    $this->actingAs($owner)->post('/invitations', ['email' => 'co@example.com', 'role' => 'owner'])
        ->assertSessionHasNoErrors();

    expect(WorkspaceInvitation::acrossWorkspaces()->sole()->role)->toBe(WorkspaceRole::Owner);
});

it('forbids editors, approvers and clients from inviting', function (WorkspaceRole $role) {
    [$workspace] = teamWorkspace();
    $user = memberOf($workspace, $role);

    $this->actingAs($user)->post('/invitations', ['email' => 'x@example.com', 'role' => 'editor'])
        ->assertForbidden();

    expect(WorkspaceInvitation::acrossWorkspaces()->count())->toBe(0);
    Notification::assertNothingSent();
})->with([WorkspaceRole::Editor, WorkspaceRole::Approver, WorkspaceRole::Client]);

it('rejects inviting someone who is already a member', function () {
    [$workspace, $owner] = teamWorkspace();
    $member = memberOf($workspace, WorkspaceRole::Editor);

    $this->actingAs($owner)->post('/invitations', ['email' => strtoupper($member->email), 'role' => 'admin'])
        ->assertSessionHasErrors(['email' => 'This person is already a member.']);

    $this->actingAs($owner)->postJson('/invitations', ['email' => $member->email, 'role' => 'admin'])
        ->assertUnprocessable();
});

it('validates email and role', function () {
    [, $owner] = teamWorkspace();

    $this->actingAs($owner)->post('/invitations', ['email' => 'not-an-email', 'role' => 'boss'])
        ->assertSessionHasErrors(['email', 'role']);
});

it('replaces a pending invitation when the same email is invited again', function () {
    [, $owner] = teamWorkspace();

    $this->actingAs($owner)->post('/invitations', ['email' => 'again@example.com', 'role' => 'editor']);
    $first = WorkspaceInvitation::acrossWorkspaces()->sole();

    $this->actingAs($owner)->post('/invitations', ['email' => 'again@example.com', 'role' => 'admin'])
        ->assertSessionHasNoErrors();

    $second = WorkspaceInvitation::acrossWorkspaces()->sole();
    expect($second->id)->not->toBe($first->id)
        ->and($second->role)->toBe(WorkspaceRole::Admin);
});

it('lets owners and admins revoke an invitation of their workspace only', function () {
    [$workspace, $owner] = teamWorkspace();
    [$other] = teamWorkspace();
    [$mine] = invitationFor($workspace, 'mine@example.com');
    [$theirs] = invitationFor($other, 'theirs@example.com');

    $this->actingAs($owner)->delete("/invitations/{$theirs->id}")->assertNotFound();
    $this->actingAs($owner)->delete("/invitations/{$mine->id}")->assertRedirect();

    expect(WorkspaceInvitation::acrossWorkspaces()->pluck('email')->all())->toBe(['theirs@example.com']);
});

it('forbids an editor from revoking', function () {
    [$workspace] = teamWorkspace();
    $editor = memberOf($workspace, WorkspaceRole::Editor);
    [$invitation] = invitationFor($workspace, 'x@example.com');

    $this->actingAs($editor)->delete("/invitations/{$invitation->id}")->assertForbidden();

    expect(WorkspaceInvitation::acrossWorkspaces()->count())->toBe(1);
});
