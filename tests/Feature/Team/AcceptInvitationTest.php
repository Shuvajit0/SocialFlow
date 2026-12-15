<?php

use App\Enums\WorkspaceRole;
use App\Http\Controllers\Team\InvitationAcceptController;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\URL;
use Inertia\Testing\AssertableInertia as Assert;

it('lets a logged-in user with the invited email accept', function () {
    [$workspace] = teamWorkspace();
    $user = User::factory()->withWorkspace()->create(['email' => 'joiner@example.com']);
    [$invitation, $token] = invitationFor($workspace, 'joiner@example.com', WorkspaceRole::Approver);

    $this->actingAs($user)->get(acceptLink($invitation, $token))
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->component('invitations/show')
            ->where('state', 'valid')
            ->where('loggedIn', true));

    $this->actingAs($user)->post("/invitations/{$invitation->id}/accept", ['token' => $token])
        ->assertRedirect('/dashboard');

    $user->refresh();
    expect($user->roleIn($workspace))->toBe(WorkspaceRole::Approver)
        ->and($user->current_workspace_id)->toBe($workspace->id)
        ->and($user->workspaces()->count())->toBe(2)
        ->and($invitation->fresh()->accepted_at)->not->toBeNull()
        ->and($invitation->fresh()->accepted_by)->toBe($user->id);
});

it('matches the email case-insensitively', function () {
    [$workspace] = teamWorkspace();
    $user = User::factory()->withWorkspace()->create(['email' => 'Mixed.Case@Example.com']);
    [$invitation, $token] = invitationFor($workspace, 'mixed.case@example.com');

    $this->actingAs($user)->post("/invitations/{$invitation->id}/accept", ['token' => $token])
        ->assertRedirect('/dashboard');

    expect($workspace->hasMember($user))->toBeTrue();
});

it('forbids accepting an invitation sent to another email', function () {
    [$workspace] = teamWorkspace();
    $user = User::factory()->withWorkspace()->create(['email' => 'someone-else@example.com']);
    [$invitation, $token] = invitationFor($workspace, 'invited@example.com');

    $this->actingAs($user)->get(acceptLink($invitation, $token))
        ->assertInertia(fn (Assert $page) => $page->where('state', 'wrong_user'));

    $this->actingAs($user)->post("/invitations/{$invitation->id}/accept", ['token' => $token])
        ->assertForbidden();

    expect($workspace->hasMember($user))->toBeFalse()
        ->and($invitation->fresh()->accepted_at)->toBeNull();
});

it('rejects an expired invitation', function () {
    [$workspace] = teamWorkspace();
    $user = User::factory()->withWorkspace()->create(['email' => 'late@example.com']);
    [$invitation, $token] = invitationFor($workspace, 'late@example.com');
    $this->travel(8)->days();

    $this->actingAs($user)->get(acceptLink($invitation, $token))
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page->where('state', 'expired'));

    $this->actingAs($user)->post("/invitations/{$invitation->id}/accept", ['token' => $token])
        ->assertSessionHasErrors(['invitation' => 'This invitation has expired. Ask for a new one.']);

    expect($workspace->hasMember($user))->toBeFalse();
});

it('rejects an invitation already used by someone else', function () {
    [$workspace] = teamWorkspace();
    $first = User::factory()->withWorkspace()->create(['email' => 'shared@example.com']);
    [$invitation, $token] = invitationFor($workspace, 'shared@example.com');
    $this->actingAs($first)->post("/invitations/{$invitation->id}/accept", ['token' => $token]);

    // The first user leaves; the link can't be reused by anyone, them included.
    $workspace->users()->detach($first->id);
    $invitation->forceFill(['accepted_by' => User::factory()->create()->id])->save();

    $this->actingAs($first)->get(acceptLink($invitation, $token))
        ->assertInertia(fn (Assert $page) => $page->where('state', 'used'));
    $this->actingAs($first)->post("/invitations/{$invitation->id}/accept", ['token' => $token])
        ->assertSessionHasErrors(['invitation' => 'This invitation has already been used.']);

    expect($workspace->hasMember($first))->toBeFalse();
});

it('is idempotent: accepting twice adds the member once and just switches', function () {
    [$workspace] = teamWorkspace();
    $user = User::factory()->withWorkspace()->create(['email' => 'twice@example.com']);
    [$invitation, $token] = invitationFor($workspace, 'twice@example.com');

    $this->actingAs($user)->post("/invitations/{$invitation->id}/accept", ['token' => $token])
        ->assertRedirect('/dashboard');

    $user->switchWorkspace($user->ownedWorkspaces()->first());

    $this->actingAs($user)->post("/invitations/{$invitation->id}/accept", ['token' => $token])
        ->assertRedirect('/dashboard')
        ->assertSessionHasNoErrors();

    expect(DB::table('workspace_user')->where('workspace_id', $workspace->id)->where('user_id', $user->id)->count())->toBe(1)
        ->and($user->fresh()->current_workspace_id)->toBe($workspace->id);

    // Opening the link again also just takes them there.
    $this->actingAs($user)->get(acceptLink($invitation, $token))->assertRedirect('/dashboard');
});

it('rejects a tampered signature', function () {
    [$workspace] = teamWorkspace();
    [$invitation, $token] = invitationFor($workspace, 'x@example.com');

    $this->get(acceptLink($invitation, $token).'x')->assertForbidden();
    $this->get("/invitations/{$invitation->id}/accept?token={$token}")->assertForbidden();
});

it('rejects a token used with another invitation (cross-workspace)', function () {
    [$workspaceA] = teamWorkspace();
    [$workspaceB] = teamWorkspace();
    $user = User::factory()->withWorkspace()->create(['email' => 'cross@example.com']);
    [$invitationA, $tokenA] = invitationFor($workspaceA, 'cross@example.com');
    [$invitationB] = invitationFor($workspaceB, 'cross@example.com', WorkspaceRole::Admin);

    // A valid signature for B's id carrying A's token: signed, but the token is not B's.
    $forged = URL::signedRoute('invitations.show', ['invitation' => $invitationB->id, 'token' => $tokenA]);
    $this->actingAs($user)->get($forged)->assertForbidden();

    $this->actingAs($user)->post("/invitations/{$invitationB->id}/accept", ['token' => $tokenA])
        ->assertForbidden();

    expect($workspaceB->hasMember($user))->toBeFalse()
        ->and($invitationB->fresh()->accepted_at)->toBeNull()
        ->and($invitationA->fresh()->accepted_at)->toBeNull();
});

it('shows guests the invitation and remembers it for registration', function () {
    [$workspace] = teamWorkspace();
    [$invitation, $token] = invitationFor($workspace, 'guest@example.com');

    $this->get(acceptLink($invitation, $token))
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->where('state', 'valid')
            ->where('loggedIn', false)
            ->where('invitation.email', 'guest@example.com')
            ->where('invitation.workspace', $workspace->name))
        ->assertSessionHas(InvitationAcceptController::SESSION_KEY, ['id' => $invitation->id, 'token' => $token]);
});

it('auto-accepts after a guest registers with the invited email (and verifies it)', function () {
    [$workspace] = teamWorkspace();
    [$invitation, $token] = invitationFor($workspace, 'newbie@example.com', WorkspaceRole::Client);

    $this->get(acceptLink($invitation, $token));
    $this->post('/register', [
        'name' => 'Newbie',
        'email' => 'newbie@example.com',
        'password' => 'password-Long-1',
        'password_confirmation' => 'password-Long-1',
    ])->assertSessionHasNoErrors();

    $user = User::query()->where('email', 'newbie@example.com')->sole();
    expect($user->roleIn($workspace))->toBe(WorkspaceRole::Client)
        ->and($user->current_workspace_id)->toBe($workspace->id)
        ->and($user->hasVerifiedEmail())->toBeTrue()
        ->and($user->workspaces()->count())->toBe(2)
        ->and($invitation->fresh()->accepted_by)->toBe($user->id)
        ->and(session(InvitationAcceptController::SESSION_KEY))->toBeNull();
});

it('does not accept when the guest registers with a different email', function () {
    [$workspace] = teamWorkspace();
    [$invitation, $token] = invitationFor($workspace, 'invited@example.com');

    $this->get(acceptLink($invitation, $token));
    $this->post('/register', [
        'name' => 'Other',
        'email' => 'other@example.com',
        'password' => 'password-Long-1',
        'password_confirmation' => 'password-Long-1',
    ])->assertSessionHasNoErrors();

    $user = User::query()->where('email', 'other@example.com')->sole();
    expect($workspace->hasMember($user))->toBeFalse()
        ->and($user->hasVerifiedEmail())->toBeFalse()
        ->and($invitation->fresh()->accepted_at)->toBeNull();
});

it('requires login to accept', function () {
    [$workspace] = teamWorkspace();
    [$invitation, $token] = invitationFor($workspace, 'x@example.com');

    $this->post("/invitations/{$invitation->id}/accept", ['token' => $token])->assertRedirect('/login');
});
