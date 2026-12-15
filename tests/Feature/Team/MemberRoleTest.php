<?php

use App\Enums\WorkspaceRole;
use App\Models\User;
use App\Services\Workspaces\WorkspaceMembers;
use Illuminate\Validation\ValidationException;
use Inertia\Testing\AssertableInertia as Assert;

it('lets an admin change an editor role', function () {
    [$workspace] = teamWorkspace();
    $admin = memberOf($workspace, WorkspaceRole::Admin);
    $editor = memberOf($workspace, WorkspaceRole::Editor);

    $this->actingAs($admin)->patch("/members/{$editor->id}", ['role' => 'approver'])
        ->assertRedirect()
        ->assertSessionHasNoErrors();

    expect($editor->roleIn($workspace))->toBe(WorkspaceRole::Approver);
});

it('forbids an admin from changing an owner or making someone an owner', function () {
    [$workspace] = teamWorkspace();
    $admin = memberOf($workspace, WorkspaceRole::Admin);
    $coOwner = memberOf($workspace, WorkspaceRole::Owner);
    $editor = memberOf($workspace, WorkspaceRole::Editor);

    $this->actingAs($admin)->patch("/members/{$coOwner->id}", ['role' => 'editor'])->assertForbidden();
    $this->actingAs($admin)->delete("/members/{$coOwner->id}")->assertForbidden();
    $this->actingAs($admin)->patch("/members/{$editor->id}", ['role' => 'owner'])->assertForbidden();

    expect($coOwner->roleIn($workspace))->toBe(WorkspaceRole::Owner)
        ->and($editor->roleIn($workspace))->toBe(WorkspaceRole::Editor);
});

it('forbids owners from demoting or removing themselves', function () {
    [$workspace] = teamWorkspace();
    $coOwner = memberOf($workspace, WorkspaceRole::Owner);

    $this->actingAs($coOwner)->patch("/members/{$coOwner->id}", ['role' => 'admin'])->assertForbidden();
    $this->actingAs($coOwner)->delete("/members/{$coOwner->id}")->assertForbidden();

    expect($coOwner->roleIn($workspace))->toBe(WorkspaceRole::Owner);
});

it('forbids anyone, co-owners included, from demoting or removing the billing owner', function () {
    [$workspace, $owner] = teamWorkspace();
    $coOwner = memberOf($workspace, WorkspaceRole::Owner);

    $this->actingAs($coOwner)->patch("/members/{$owner->id}", ['role' => 'admin'])->assertForbidden();
    $this->actingAs($coOwner)->delete("/members/{$owner->id}")->assertForbidden();
    $this->actingAs($owner)->patch("/members/{$owner->id}", ['role' => 'admin'])->assertForbidden();

    expect($owner->roleIn($workspace))->toBe(WorkspaceRole::Owner);
});

it('lets a co-owner demote and remove another co-owner', function () {
    [$workspace] = teamWorkspace();
    $a = memberOf($workspace, WorkspaceRole::Owner);
    $b = memberOf($workspace, WorkspaceRole::Owner);

    $this->actingAs($a)->patch("/members/{$b->id}", ['role' => 'editor'])->assertSessionHasNoErrors();
    expect($b->roleIn($workspace))->toBe(WorkspaceRole::Editor);

    $this->actingAs($a)->delete("/members/{$b->id}")->assertSessionHasNoErrors();
    expect($workspace->hasMember($b))->toBeFalse();
});

it('forbids editors from managing members', function () {
    [$workspace] = teamWorkspace();
    $editor = memberOf($workspace, WorkspaceRole::Editor);
    $other = memberOf($workspace, WorkspaceRole::Client);

    $this->actingAs($editor)->patch("/members/{$other->id}", ['role' => 'admin'])->assertForbidden();
    $this->actingAs($editor)->delete("/members/{$other->id}")->assertForbidden();
});

it('returns 404 for a user who is not a member of the current workspace', function () {
    [, $owner] = teamWorkspace();
    [$other] = teamWorkspace();
    $outsider = memberOf($other, WorkspaceRole::Editor);

    $this->actingAs($owner)->patch("/members/{$outsider->id}", ['role' => 'admin'])->assertNotFound();
    $this->actingAs($owner)->delete("/members/{$outsider->id}")->assertNotFound();

    expect($outsider->roleIn($other))->toBe(WorkspaceRole::Editor);
});

it('clears the removed member current workspace', function () {
    [$workspace, $owner] = teamWorkspace();
    $editor = memberOf($workspace, WorkspaceRole::Editor);
    expect($editor->current_workspace_id)->toBe($workspace->id);

    $this->actingAs($owner)->delete("/members/{$editor->id}")->assertRedirect();

    expect($editor->fresh()->current_workspace_id)->toBeNull();
    $this->actingAs($editor->fresh())->get('/dashboard')->assertRedirect('/workspaces/create');
});

it('refuses to touch the billing owner at the service level', function () {
    [$workspace, $owner] = teamWorkspace();
    memberOf($workspace, WorkspaceRole::Owner);
    $members = app(WorkspaceMembers::class);

    expect(fn () => $members->changeRole($workspace, $owner, WorkspaceRole::Admin))->toThrow(ValidationException::class)
        ->and(fn () => $members->remove($workspace, $owner))->toThrow(ValidationException::class)
        ->and($owner->roleIn($workspace))->toBe(WorkspaceRole::Owner);
});

it('keeps at least one owner at the service level', function () {
    [$workspace, $owner] = teamWorkspace();
    $soleOwner = memberOf($workspace, WorkspaceRole::Owner);
    // Simulate a workspace whose billing owner no longer holds the owner role.
    $workspace->users()->updateExistingPivot($owner->id, ['role' => WorkspaceRole::Admin->value]);
    $members = app(WorkspaceMembers::class);

    expect(fn () => $members->changeRole($workspace, $soleOwner, WorkspaceRole::Editor))
        ->toThrow(ValidationException::class, 'A workspace needs at least one owner.')
        ->and(fn () => $members->remove($workspace, $soleOwner))
        ->toThrow(ValidationException::class, 'A workspace needs at least one owner.')
        ->and($soleOwner->roleIn($workspace))->toBe(WorkspaceRole::Owner);
});

it('shows members with per-row permissions', function () {
    [$workspace, $owner] = teamWorkspace();
    $admin = memberOf($workspace, WorkspaceRole::Admin);
    $coOwner = memberOf($workspace, WorkspaceRole::Owner);
    $editor = memberOf($workspace, WorkspaceRole::Editor);

    $this->actingAs($admin)->get('/members')
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->component('members/index')
            ->where('canManage', true)
            ->where('assignableRoles', ['admin', 'editor', 'approver', 'client'])
            ->has('members', 4)
            ->where('members.0.id', $owner->id)
            ->where('members.0.is_billing_owner', true)
            ->where('members.0.can_change_role', false)
            ->where('members.0.can_remove', false)
            ->where('members.1.is_you', true)
            ->where('members.1.can_remove', false)
            ->where('members.2.id', $coOwner->id)
            ->where('members.2.can_change_role', false)
            ->where('members.3.id', $editor->id)
            ->where('members.3.can_change_role', true)
            ->where('members.3.can_remove', true));

    $this->actingAs(User::find($editor->id))->get('/members')
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->where('canManage', false)
            ->where('invitations', [])
            ->where('assignableRoles', []));
});
