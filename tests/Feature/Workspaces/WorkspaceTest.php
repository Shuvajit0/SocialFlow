<?php

use App\Enums\WorkspaceRole;
use App\Models\Channel;
use App\Models\User;
use App\Models\Workspace;
use Illuminate\Support\Facades\DB;

it('gives the owner an owner membership and makes it their current workspace', function () {
    $workspace = Workspace::factory()->create();
    $owner = $workspace->owner->fresh();

    expect($owner->roleIn($workspace))->toBe(WorkspaceRole::Owner)
        ->and($owner->current_workspace_id)->toBe($workspace->id)
        ->and($workspace->hasMember($owner))->toBeTrue();
});

it('generates a unique slug when none is given', function () {
    $owner = User::factory()->create();

    $a = Workspace::createFor($owner, 'Acme Agency');
    $b = Workspace::createFor($owner, 'Acme Agency');

    expect($a->slug)->toStartWith('acme-agency-')
        ->and($a->slug)->not->toBe($b->slug);
});

it('adds members with roles and lets a user belong to many workspaces', function () {
    $user = User::factory()->create();
    $agency = Workspace::factory()->create();
    $client = Workspace::factory()->create();

    $agency->addMember($user, WorkspaceRole::Editor);
    $client->addMember($user, WorkspaceRole::Approver);

    expect($user->workspaces()->pluck('workspaces.id')->all())
        ->toEqualCanonicalizing([$agency->id, $client->id])
        ->and($user->roleIn($agency))->toBe(WorkspaceRole::Editor)
        ->and($user->roleIn($client))->toBe(WorkspaceRole::Approver)
        ->and($user->roleIn(Workspace::factory()->create()))->toBeNull();
});

it('updates the role when a member is added again instead of duplicating', function () {
    $user = User::factory()->create();
    $workspace = Workspace::factory()->create();

    $workspace->addMember($user, WorkspaceRole::Editor);
    $workspace->addMember($user, WorkspaceRole::Admin);

    expect($workspace->users()->whereKey($user->id)->count())->toBe(1)
        ->and($user->roleIn($workspace))->toBe(WorkspaceRole::Admin);
});

it('only lets members switch to a workspace', function () {
    $user = User::factory()->withWorkspace()->create();
    $own = $user->currentWorkspace;
    $foreign = Workspace::factory()->create();

    expect($user->switchWorkspace($foreign))->toBeFalse()
        ->and($user->fresh()->current_workspace_id)->toBe($own->id);

    $foreign->addMember($user, WorkspaceRole::Editor);

    expect($user->switchWorkspace($foreign))->toBeTrue()
        ->and($user->fresh()->current_workspace_id)->toBe($foreign->id);
});

it('casts settings and agent fields', function () {
    $workspace = Workspace::factory()->create([
        'settings' => ['approval_required' => true],
        'agent_daily_cap' => 5,
    ])->fresh();

    expect($workspace->settings)->toBe(['approval_required' => true])
        ->and($workspace->agent_paused)->toBeFalse()
        ->and($workspace->agent_daily_cap)->toBe(5)
        ->and($workspace->plan)->toBe('free');
});

it('cascades memberships and channels when a workspace is deleted', function () {
    $workspace = Workspace::factory()->create();
    Channel::factory()->for($workspace)->count(2)->create();

    $workspace->delete();

    expect(DB::table('workspace_user')->where('workspace_id', $workspace->id)->count())->toBe(0)
        ->and(Channel::acrossWorkspaces()->count())->toBe(0)
        ->and($workspace->owner->fresh()->current_workspace_id)->toBeNull();
});
