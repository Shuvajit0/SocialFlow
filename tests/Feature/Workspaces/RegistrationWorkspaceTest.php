<?php

use App\Enums\WorkspaceRole;
use App\Models\User;

it('creates a personal workspace owned by a newly registered user', function () {
    $this->post(route('register.store'), [
        'name' => 'Rina Das',
        'email' => 'rina@example.com',
        'password' => 'password',
        'password_confirmation' => 'password',
    ])->assertRedirect(route('dashboard', absolute: false));

    $user = User::where('email', 'rina@example.com')->firstOrFail();
    $workspace = $user->currentWorkspace;

    expect($workspace)->not->toBeNull()
        ->and($workspace->name)->toBe("Rina Das's Workspace")
        ->and($workspace->owner_id)->toBe($user->id)
        ->and($user->roleIn($workspace))->toBe(WorkspaceRole::Owner)
        ->and($user->workspaces()->count())->toBe(1);
});
