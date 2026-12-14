<?php

use App\Enums\SocialProvider as Platform;
use App\Enums\WorkspaceRole;
use App\Models\Channel;
use App\Models\User;
use App\Models\Workspace;
use Illuminate\Support\Facades\DB;
use Inertia\Testing\AssertableInertia as Assert;

beforeEach(function () {
    $this->owner = User::factory()->withWorkspace()->create();
    $this->workspace = $this->owner->currentWorkspace;
});

function connectChannel($test, User $user, string $provider = 'facebook')
{
    $redirect = $test->actingAs($user)->post(route('channels.connect', $provider));
    $redirect->assertRedirect();

    return $test->get($redirect->headers->get('Location'));
}

it('connects a fake channel with one click', function () {
    connectChannel($this, $this->owner)
        ->assertRedirect(route('channels.index'))
        ->assertSessionHas('status');

    $channel = Channel::acrossWorkspaces()->sole();

    expect($channel->workspace_id)->toBe($this->workspace->id)
        ->and($channel->provider)->toBe(Platform::Facebook)
        ->and($channel->isActive())->toBeTrue()
        ->and($channel->token_expires_at->isFuture())->toBeTrue()
        ->and(DB::table('channels')->value('access_token'))->not->toContain('fake_access_');
});

it('lets an admin connect a channel', function () {
    $admin = User::factory()->create();
    $this->workspace->addMember($admin, WorkspaceRole::Admin);
    $admin->switchWorkspace($this->workspace);

    connectChannel($this, $admin, 'instagram')->assertRedirect(route('channels.index'));

    expect(Channel::acrossWorkspaces()->sole()->provider)->toBe(Platform::Instagram);
});

it('forbids editors from connecting channels', function () {
    $editor = User::factory()->create();
    $this->workspace->addMember($editor, WorkspaceRole::Editor);
    $editor->switchWorkspace($this->workspace);

    $this->actingAs($editor)->post(route('channels.connect', 'facebook'))->assertForbidden();
});

it('rejects a callback with a wrong state', function () {
    $this->actingAs($this->owner)->post(route('channels.connect', 'facebook'));

    $this->get(route('channels.callback', ['provider' => 'facebook', 'code' => 'fake_x', 'state' => 'forged']))
        ->assertForbidden();

    expect(Channel::acrossWorkspaces()->count())->toBe(0);
});

it('rejects a callback without a started connect', function () {
    $this->actingAs($this->owner)
        ->get(route('channels.callback', ['provider' => 'facebook', 'code' => 'fake_x', 'state' => 'anything']))
        ->assertForbidden();
});

it('lists only the current workspace channels', function () {
    Channel::factory()->for($this->workspace)->create(['name' => 'Mine']);
    Channel::factory()->for(Workspace::factory())->create(['name' => 'Theirs']);

    $this->actingAs($this->owner)
        ->get(route('channels.index'))
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->component('channels/index')
            ->has('channels', 1)
            ->where('channels.0.name', 'Mine')
            ->where('canManage', true)
            ->where('fake', true)
            ->has('providers', count(Platform::cases())));
});
