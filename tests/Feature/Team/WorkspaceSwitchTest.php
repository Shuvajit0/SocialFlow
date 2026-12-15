<?php

use App\Enums\WorkspaceRole;
use App\Models\User;
use App\Models\Workspace;
use Inertia\Testing\AssertableInertia as Assert;

it('switches to a workspace the user belongs to', function () {
    $user = User::factory()->withWorkspace()->create();
    // Fixed names: the switcher sorts by name.
    $user->currentWorkspace->update(['name' => 'Zeta Studio']);
    $other = Workspace::factory()->create(['name' => 'Client Co']);
    $other->addMember($user, WorkspaceRole::Editor);

    $this->actingAs($user)->put('/current-workspace', ['workspace_id' => $other->id])
        ->assertRedirect('/dashboard');

    expect($user->fresh()->current_workspace_id)->toBe($other->id);

    $this->actingAs($user->fresh())->get('/dashboard')
        ->assertInertia(fn (Assert $page) => $page
            ->where('currentWorkspace.id', $other->id)
            ->where('currentWorkspace.role', 'editor')
            ->has('workspaces', 2)
            ->where('workspaces.0.name', 'Client Co')
            ->where('workspaces.0.role', 'editor')
            ->where('workspaces.1.role', 'owner'));
});

it('refuses to switch to a workspace the user is not in', function () {
    $user = User::factory()->withWorkspace()->create();
    $current = $user->fresh()->current_workspace_id;
    $foreign = Workspace::factory()->create();

    $this->actingAs($user)->put('/current-workspace', ['workspace_id' => $foreign->id])->assertForbidden();
    $this->actingAs($user)->put('/current-workspace', ['workspace_id' => 999999])->assertForbidden();

    expect($user->fresh()->current_workspace_id)->toBe($current);
});

it('creates a workspace owned by the user and makes it current', function () {
    $user = User::factory()->withWorkspace()->create();

    $this->actingAs($user)->post('/workspaces', ['name' => '  Second Brand  '])
        ->assertRedirect('/dashboard');

    $workspace = Workspace::query()->where('name', 'Second Brand')->sole();
    expect($workspace->owner_id)->toBe($user->id)
        ->and($user->roleIn($workspace))->toBe(WorkspaceRole::Owner)
        ->and($user->fresh()->current_workspace_id)->toBe($workspace->id)
        ->and($workspace->plan)->toBe('free');
});

it('validates the workspace name', function () {
    $user = User::factory()->withWorkspace()->create();

    $this->actingAs($user)->post('/workspaces', ['name' => ''])->assertSessionHasErrors('name');
    $this->actingAs($user)->post('/workspaces', ['name' => str_repeat('a', 81)])->assertSessionHasErrors('name');
});

it('shows the create form to users without a workspace', function () {
    $user = User::factory()->create();

    $this->actingAs($user)->get('/dashboard')->assertRedirect('/workspaces/create');
    $this->actingAs($user)->get('/workspaces/create')
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page->component('workspaces/create')->where('hasWorkspace', false));
});
