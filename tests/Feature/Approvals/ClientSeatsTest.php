<?php

use App\Enums\WorkspaceRole;
use App\Services\Plans\PlanLimits;
use Illuminate\Support\Facades\Notification;
use Inertia\Testing\AssertableInertia as Assert;

beforeEach(fn () => Notification::fake());

it('does not count clients as seats', function () {
    [$workspace, $owner] = teamWorkspace('free'); // 1 seat, 1 client

    memberOf($workspace, WorkspaceRole::Client);

    $this->actingAs($owner->fresh())->post('/invitations', ['email' => 'editor@example.com', 'role' => 'editor'])
        ->assertSessionHasNoErrors();

    $limits = app(PlanLimits::class);
    expect($limits->seatsUsed($workspace))->toBe(1)
        ->and($limits->clientsUsed($workspace))->toBe(1);
});

it('limits clients by max_clients, separately from seats', function () {
    [$workspace, $owner] = teamWorkspace('free');

    $this->actingAs($owner)->post('/invitations', ['email' => 'client1@example.com', 'role' => 'client'])
        ->assertSessionHasNoErrors();
    $this->actingAs($owner)->post('/invitations', ['email' => 'client2@example.com', 'role' => 'client'])
        ->assertSessionHasErrors(['email' => 'Your plan allows 1 client. Upgrade to invite more.']);

    // The member seat is still free.
    $this->actingAs($owner)->post('/invitations', ['email' => 'editor@example.com', 'role' => 'editor'])
        ->assertSessionHasNoErrors();
});

it('reads max_clients from config/plans.php', function (string $plan, ?int $max) {
    [$workspace] = teamWorkspace($plan);

    expect(app(PlanLimits::class)->maxClients($workspace))->toBe($max);
})->with([['free', 1], ['starter', 3], ['pro', 10], ['agency', null]]);

it('applies the client limit when a role changes to or from client', function () {
    [$workspace, $owner] = teamWorkspace('free');
    memberOf($workspace, WorkspaceRole::Client);
    $editor = memberOf($workspace, WorkspaceRole::Editor);

    // No client slot left.
    $this->actingAs($owner)->patch("/members/{$editor->id}", ['role' => 'client'])
        ->assertSessionHasErrors(['role' => 'Your plan allows 1 client. Upgrade to invite more.']);
    expect($editor->roleIn($workspace))->toBe(WorkspaceRole::Editor);

    [$other, $otherOwner] = teamWorkspace('free');
    $client = memberOf($other, WorkspaceRole::Client);
    memberOf($other, WorkspaceRole::Editor);

    // The only seat is taken: a client can't become an editor.
    $this->actingAs($otherOwner)->patch("/members/{$client->id}", ['role' => 'editor'])
        ->assertSessionHasErrors(['role' => 'Your plan allows 1 member. Upgrade to invite more.']);
});

it('shows client usage on the team page', function () {
    [$workspace, $owner] = teamWorkspace('starter');
    memberOf($workspace, WorkspaceRole::Client);

    $this->actingAs($owner)->get('/members')
        ->assertInertia(fn (Assert $page) => $page
            ->where('seats.used', 0)
            ->where('clients.used', 1)
            ->where('clients.max', 3)
            ->where('clients.canInvite', true));
});
