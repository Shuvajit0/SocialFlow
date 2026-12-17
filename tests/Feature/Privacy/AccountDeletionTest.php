<?php

use App\Enums\WorkspaceRole;
use App\Models\DataExport;
use App\Models\Post;
use App\Models\User;
use App\Notifications\AccountDeletedNotification;
use App\Notifications\WorkspaceDeletedNotification;
use App\Support\CurrentWorkspace;
use Illuminate\Notifications\AnonymousNotifiable;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;

beforeEach(function () {
    Storage::fake('local');
    config(['media.disk' => 'local']);
    [$this->workspace, $this->owner] = teamWorkspace('pro');
    $this->owner->switchWorkspace($this->workspace);
});

function deleteAccount(User $user, array $data = [])
{
    return test()->actingAs($user)->from(route('profile.edit'))
        ->delete(route('profile.destroy'), ['password' => 'password', 'confirmation' => 'DELETE', ...$data]);
}

it('blocks a billing owner until their workspaces are transferred or deleted', function () {
    deleteAccount($this->owner)
        ->assertRedirect(route('profile.edit'))
        ->assertSessionHasErrors(['account' => 'Transfer or delete the workspaces you own first: '.$this->workspace->name.'.']);

    $this->assertAuthenticated();
    expect($this->owner->fresh())->not->toBeNull()
        ->and($this->workspace->fresh())->not->toBeNull();
});

it('lists the owned workspaces on the profile page', function () {
    $this->actingAs($this->owner)->get(route('profile.edit'))
        ->assertInertia(fn ($page) => $page->where('ownedWorkspaces.0.name', $this->workspace->name));
});

it('deletes a member account and keeps the workspace content', function () {
    Notification::fake();
    $editor = memberOf($this->workspace, WorkspaceRole::Editor);

    $post = app(CurrentWorkspace::class)->runAs($this->workspace, fn () => Post::factory()->create([
        'workspace_id' => $this->workspace->id,
        'author_id' => $editor->id,
    ]));

    $uuid = (string) Str::uuid();
    DataExport::query()->create(['user_id' => $editor->id, 'uuid' => $uuid, 'status' => DataExport::READY, 'disk' => 'local', 'path' => "exports/{$editor->id}/{$uuid}.zip", 'expires_at' => now()->addDay()]);
    Storage::disk('local')->put("exports/{$editor->id}/{$uuid}.zip", 'zip');
    $editor->notify(new WorkspaceDeletedNotification('Gone'));
    invitationFor($this->workspace, $editor->email);

    deleteAccount($editor)->assertRedirect('/');

    $this->assertGuest();
    expect(User::find($editor->id))->toBeNull()
        ->and(DB::table('workspace_user')->where('user_id', $editor->id)->exists())->toBeFalse()
        ->and(DB::table('data_exports')->where('user_id', $editor->id)->exists())->toBeFalse()
        ->and(DB::table('notifications')->where('notifiable_id', $editor->id)->exists())->toBeFalse()
        ->and(DB::table('workspace_invitations')->where('email', $editor->email)->exists())->toBeFalse()
        // Their posts belong to the workspace: kept, author cleared.
        ->and(Post::acrossWorkspaces()->find($post->id)?->author_id)->toBeNull()
        ->and($this->workspace->fresh())->not->toBeNull();

    Storage::disk('local')->assertMissing("exports/{$editor->id}/{$uuid}.zip");

    Notification::assertSentTo(new AnonymousNotifiable, AccountDeletedNotification::class,
        fn ($n, $channels, $notifiable) => $notifiable->routes['mail'] === [$editor->email => $editor->name]);

    // The account is gone: logging in again fails.
    $this->post(route('login.store'), ['email' => $editor->email, 'password' => 'password']);
    $this->assertGuest();
});

it('lets a former owner delete their account after a transfer', function () {
    $admin = memberOf($this->workspace, WorkspaceRole::Admin);

    $this->actingAs($this->owner)->post(route('workspace.transfer'), ['user_id' => $admin->id, 'password' => 'password'])
        ->assertSessionHasNoErrors();

    deleteAccount($this->owner)->assertRedirect('/');

    expect(User::find($this->owner->id))->toBeNull()
        ->and($this->workspace->fresh()->owner_id)->toBe($admin->id);
});

it('needs the password and DELETE typed', function (array $data, string $error) {
    $editor = memberOf($this->workspace, WorkspaceRole::Editor);

    deleteAccount($editor, $data)->assertSessionHasErrors($error);

    expect(User::find($editor->id))->not->toBeNull();
})->with([
    'wrong password' => [['password' => 'nope'], 'password'],
    'no confirmation' => [['confirmation' => ''], 'confirmation'],
    'lowercase' => [['confirmation' => 'delete'], 'confirmation'],
]);
