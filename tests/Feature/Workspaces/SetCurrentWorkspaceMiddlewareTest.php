<?php

use App\Enums\WorkspaceRole;
use App\Models\User;
use App\Models\Workspace;
use App\Support\CurrentWorkspace;
use Illuminate\Support\Facades\Route;
use Inertia\Testing\AssertableInertia as Assert;

beforeEach(function () {
    Route::middleware(['web', 'auth', 'workspace'])
        ->get('/_test/current-workspace', fn (CurrentWorkspace $current) => ['id' => $current->id()]);
});

it('uses the user\'s current workspace when they are a member', function () {
    $user = User::factory()->withWorkspace()->create();
    $workspace = $user->currentWorkspace;

    $this->actingAs($user)
        ->getJson('/_test/current-workspace')
        ->assertOk()
        ->assertExactJson(['id' => $workspace->id]);
});

it('shares the current workspace with Inertia pages', function () {
    $user = User::factory()->withWorkspace()->create();
    $workspace = $user->currentWorkspace;

    $this->actingAs($user)
        ->get(route('dashboard'))
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->where('currentWorkspace.id', $workspace->id)
            ->where('currentWorkspace.name', $workspace->name));
});

it('switches to the first workspace when the user is not a member of the current one', function () {
    $user = User::factory()->create();
    $first = Workspace::factory()->create();
    $second = Workspace::factory()->create();
    $foreign = Workspace::factory()->create();

    $second->addMember($user, WorkspaceRole::Editor);
    $first->addMember($user, WorkspaceRole::Editor);
    $user->forceFill(['current_workspace_id' => $foreign->id])->save();

    $this->actingAs($user)
        ->getJson('/_test/current-workspace')
        ->assertOk()
        ->assertExactJson(['id' => $first->id]);

    expect($user->fresh()->current_workspace_id)->toBe($first->id);
});

it('switches to the first workspace when current_workspace_id is empty or points nowhere', function () {
    $user = User::factory()->create();
    $workspace = Workspace::factory()->create();
    $workspace->addMember($user, WorkspaceRole::Editor);

    $user->forceFill(['current_workspace_id' => null])->save();

    $this->actingAs($user)
        ->getJson('/_test/current-workspace')
        ->assertExactJson(['id' => $workspace->id]);

    expect($user->fresh()->current_workspace_id)->toBe($workspace->id);

    // A deleted workspace nulls the FK; the user is moved to what remains.
    $other = Workspace::factory()->create();
    $other->addMember($user, WorkspaceRole::Admin);
    $user->switchWorkspace($workspace);
    $workspace->delete();

    $this->actingAs($user->fresh())
        ->getJson('/_test/current-workspace')
        ->assertExactJson(['id' => $other->id]);

    expect($user->fresh()->current_workspace_id)->toBe($other->id);
});

it('redirects a user without any workspace to the create page', function () {
    $user = User::factory()->create();

    $this->actingAs($user)
        ->get(route('dashboard'))
        ->assertRedirect(route('workspaces.create'));

    expect(app(CurrentWorkspace::class)->has())->toBeFalse();
});

it('serves the create page without redirecting to itself', function () {
    $user = User::factory()->create();

    $this->actingAs($user)
        ->get(route('workspaces.create'))
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page->component('workspaces/create'));
});

it('leaves guests to the auth middleware', function () {
    $this->get(route('dashboard'))->assertRedirect(route('login'));
});
