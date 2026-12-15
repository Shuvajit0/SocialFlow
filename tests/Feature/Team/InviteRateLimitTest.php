<?php

use App\Enums\WorkspaceRole;
use App\Models\WorkspaceInvitation;
use Illuminate\Support\Facades\Notification;

beforeEach(fn () => Notification::fake());

it('limits invitation emails per workspace per hour', function () {
    config(['team.invites.per_workspace_per_hour' => 20]);
    [, $owner] = teamWorkspace('agency');

    foreach (range(1, 20) as $i) {
        $this->actingAs($owner)->post('/invitations', ['email' => "p{$i}@example.com", 'role' => 'editor'])
            ->assertSessionHasNoErrors();
    }

    $this->actingAs($owner)->postJson('/invitations', ['email' => 'p21@example.com', 'role' => 'editor'])
        ->assertTooManyRequests()
        ->assertJsonPath('errors.email.0', fn (string $m) => str_starts_with($m, 'Too many invitations. Try again in'));
    $this->actingAs($owner)->post('/invitations', ['email' => 'p21@example.com', 'role' => 'editor'])
        ->assertSessionHasErrors('email');

    expect(WorkspaceInvitation::acrossWorkspaces()->count())->toBe(20);
    Notification::assertCount(20);

    $this->travel(61)->minutes();

    $this->actingAs($owner)->post('/invitations', ['email' => 'p21@example.com', 'role' => 'editor'])
        ->assertSessionHasNoErrors();
});

it('limits invitation emails per user per day, across workspaces', function () {
    config(['team.invites.per_workspace_per_hour' => 100, 'team.invites.per_user_per_day' => 3]);
    [$first, $owner] = teamWorkspace('agency');
    [$second] = teamWorkspace('agency');
    $second->addMember($owner, WorkspaceRole::Admin);

    foreach (range(1, 2) as $i) {
        $this->actingAs($owner)->post('/invitations', ['email' => "a{$i}@example.com", 'role' => 'editor'])
            ->assertSessionHasNoErrors();
    }

    $owner->switchWorkspace($second);
    $this->actingAs($owner)->post('/invitations', ['email' => 'b1@example.com', 'role' => 'editor'])
        ->assertSessionHasNoErrors();
    $this->actingAs($owner)->postJson('/invitations', ['email' => 'b2@example.com', 'role' => 'editor'])
        ->assertTooManyRequests();

    $this->travel(2)->hours();
    $this->actingAs($owner)->postJson('/invitations', ['email' => 'b2@example.com', 'role' => 'editor'])
        ->assertTooManyRequests();

    $this->travel(1)->days();
    $this->actingAs($owner)->post('/invitations', ['email' => 'b2@example.com', 'role' => 'editor'])
        ->assertSessionHasNoErrors();
});

it('does not use up the rate limit on refused invitations', function () {
    config(['team.invites.per_workspace_per_hour' => 2]);
    [$workspace, $owner] = teamWorkspace('free');
    invitationFor($workspace, 'taken@example.com');

    foreach (range(1, 3) as $i) {
        $this->actingAs($owner)->post('/invitations', ['email' => "p{$i}@example.com", 'role' => 'editor'])
            ->assertSessionHasErrors(['email' => 'Your plan allows 1 member. Upgrade to invite more.']);
    }
});
