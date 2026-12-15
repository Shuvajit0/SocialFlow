<?php

use App\Enums\WorkspaceRole;
use App\Models\User;
use App\Models\WorkspaceInvitation;
use App\Services\Plans\PlanLimits;
use Illuminate\Support\Facades\Notification;
use Inertia\Testing\AssertableInertia as Assert;

beforeEach(fn () => Notification::fake());

it('allows one invitation on the free plan, then refuses with a clear message', function () {
    [, $owner] = teamWorkspace('free');

    $this->actingAs($owner)->post('/invitations', ['email' => 'one@example.com', 'role' => 'editor'])
        ->assertSessionHasNoErrors();
    $this->actingAs($owner)->post('/invitations', ['email' => 'two@example.com', 'role' => 'editor'])
        ->assertSessionHasErrors(['email' => 'Your plan allows 1 member. Upgrade to invite more.']);
    $this->actingAs($owner)->postJson('/invitations', ['email' => 'two@example.com', 'role' => 'editor'])
        ->assertUnprocessable()
        ->assertJsonPath('errors.email.0', 'Your plan allows 1 member. Upgrade to invite more.');

    expect(WorkspaceInvitation::acrossWorkspaces()->pluck('email')->all())->toBe(['one@example.com']);
});

it('counts pending invitations, but not expired ones', function () {
    [$workspace] = teamWorkspace('starter');
    memberOf($workspace, WorkspaceRole::Editor);
    invitationFor($workspace, 'pending@example.com');
    invitationFor($workspace, 'expired@example.com', attributes: ['expires_at' => now()->subDay()]);
    invitationFor($workspace, 'accepted@example.com', attributes: ['accepted_at' => now()]);

    expect(app(PlanLimits::class)->seatsUsed($workspace))->toBe(2);
});

it('gives the seat back when an invitation is revoked', function () {
    [$workspace, $owner] = teamWorkspace('free');
    [$invitation] = invitationFor($workspace, 'first@example.com');

    $this->actingAs($owner)->post('/invitations', ['email' => 'second@example.com', 'role' => 'editor'])
        ->assertSessionHasErrors('email');

    $this->actingAs($owner)->delete("/invitations/{$invitation->id}");

    $this->actingAs($owner)->post('/invitations', ['email' => 'second@example.com', 'role' => 'editor'])
        ->assertSessionHasNoErrors();
});

it('lets a re-invite of the same email through at the limit', function () {
    [$workspace, $owner] = teamWorkspace('free');
    invitationFor($workspace, 'same@example.com');

    $this->actingAs($owner)->post('/invitations', ['email' => 'same@example.com', 'role' => 'admin'])
        ->assertSessionHasNoErrors();
});

it('lets only one of two pending invitations be accepted on the free plan', function () {
    [$workspace] = teamWorkspace('free');
    [$a, $tokenA] = invitationFor($workspace, 'a@example.com');
    [$b, $tokenB] = invitationFor($workspace, 'b@example.com');
    $userA = User::factory()->withWorkspace()->create(['email' => 'a@example.com']);
    $userB = User::factory()->withWorkspace()->create(['email' => 'b@example.com']);

    $this->actingAs($userA)->post("/invitations/{$a->id}/accept", ['token' => $tokenA])
        ->assertRedirect('/dashboard');
    $this->actingAs($userB)->post("/invitations/{$b->id}/accept", ['token' => $tokenB])
        ->assertSessionHasErrors('invitation');

    expect($workspace->hasMember($userA))->toBeTrue()
        ->and($workspace->hasMember($userB))->toBeFalse()
        ->and($b->fresh()->accepted_at)->toBeNull()
        ->and(session('errors')->first('invitation'))->toContain('no free seats');
});

it('keeps existing members after a downgrade, but blocks new invitations', function () {
    [$workspace, $owner] = teamWorkspace('pro');
    $members = collect(range(1, 3))->map(fn () => memberOf($workspace, WorkspaceRole::Editor));

    $workspace->update(['plan' => 'free']);

    $this->actingAs($owner)->get('/members')
        ->assertInertia(fn (Assert $page) => $page
            ->has('members', 4)
            ->where('seats.used', 3)
            ->where('seats.max', 1)
            ->where('seats.canInvite', false));

    $this->actingAs($owner)->post('/invitations', ['email' => 'new@example.com', 'role' => 'editor'])
        ->assertSessionHasErrors(['email' => 'Your plan allows 1 member. Upgrade to invite more.']);

    $members->each(fn (User $m) => expect($workspace->hasMember($m))->toBeTrue());
});

it('has no seat limit on the agency plan', function () {
    config(['team.invites.per_workspace_per_hour' => 100, 'team.invites.per_user_per_day' => 100]);
    [, $owner] = teamWorkspace('agency');

    foreach (range(1, 30) as $i) {
        $this->actingAs($owner)->post('/invitations', ['email' => "p{$i}@example.com", 'role' => 'editor'])
            ->assertSessionHasNoErrors();
    }

    expect(WorkspaceInvitation::acrossWorkspaces()->count())->toBe(30);

    $this->actingAs($owner)->get('/members')
        ->assertInertia(fn (Assert $page) => $page->where('seats.used', 30)->where('seats.max', null)->where('seats.canInvite', true));
});

it('treats an unknown plan as free', function () {
    [$workspace] = teamWorkspace('legacy-gold');

    expect(app(PlanLimits::class)->maxMembers($workspace))->toBe(1);
});

it('still counts a member promoted to owner as a seat', function () {
    [$workspace, $owner] = teamWorkspace('free');
    $member = memberOf($workspace, WorkspaceRole::Editor);

    $this->actingAs($owner)->patch("/members/{$member->id}", ['role' => 'owner'])->assertSessionHasNoErrors();

    expect(app(PlanLimits::class)->seatsUsed($workspace))->toBe(1);
    $this->actingAs($owner)->post('/invitations', ['email' => 'new@example.com', 'role' => 'editor'])
        ->assertSessionHasErrors('email');
});

it('counts a pending owner invitation as a seat', function () {
    [$workspace, $owner] = teamWorkspace('free');

    $this->actingAs($owner)->post('/invitations', ['email' => 'co@example.com', 'role' => 'owner'])
        ->assertSessionHasNoErrors();

    expect(app(PlanLimits::class)->seatsUsed($workspace))->toBe(1);
    $this->actingAs($owner)->post('/invitations', ['email' => 'next@example.com', 'role' => 'editor'])
        ->assertSessionHasErrors('email');
});

it('shares the seat count with the members page', function () {
    [$workspace, $owner] = teamWorkspace('starter');
    memberOf($workspace, WorkspaceRole::Admin);
    invitationFor($workspace, 'p@example.com');

    $this->actingAs($owner)->get('/members')
        ->assertInertia(fn (Assert $page) => $page
            ->where('seats.used', 2)
            ->where('seats.max', 5)
            ->where('seats.canInvite', true)
            ->has('invitations', 1));
});
