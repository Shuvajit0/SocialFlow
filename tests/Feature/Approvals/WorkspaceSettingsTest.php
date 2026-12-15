<?php

use App\Enums\SocialProvider;
use App\Enums\WorkspaceRole;
use App\Models\User;
use App\Support\ApprovalSettings;
use Inertia\Testing\AssertableInertia as Assert;

beforeEach(function () {
    $this->owner = User::factory()->withWorkspace()->create();
    $this->workspace = $this->owner->currentWorkspace;
    $this->facebook = channelIn($this->workspace, SocialProvider::Facebook);
});

it('defaults to approval off with owner/admin bypass on', function () {
    $this->actingAs($this->owner)->get('/workspace/settings')
        ->assertInertia(fn (Assert $page) => $page
            ->component('workspace-settings/index')
            ->where('approval', ['required' => false, 'channel_ids' => [], 'admins_bypass' => true, 'allow_self_approval' => false]));
});

it('lets owners and admins save the approval settings', function (string $role) {
    $user = $role === 'owner' ? $this->owner : memberOf($this->workspace, WorkspaceRole::Admin);
    $this->workspace->update(['settings' => ['other' => 'kept']]);

    $this->actingAs($user)->put('/workspace/settings', [
        'required' => true,
        'channel_ids' => [$this->facebook->id],
        'admins_bypass' => false,
        'allow_self_approval' => true,
    ])->assertSessionHasNoErrors()->assertRedirect();

    $workspace = $this->workspace->fresh();
    $settings = ApprovalSettings::fromWorkspace($workspace);
    expect($settings->required)->toBeTrue()
        ->and($settings->channelIds)->toBe([$this->facebook->id])
        ->and($settings->adminsBypass)->toBeFalse()
        ->and($settings->allowSelfApproval)->toBeTrue()
        ->and($workspace->settings['other'])->toBe('kept');
})->with(['owner', 'admin']);

it('forbids other roles', function (string $role) {
    $user = memberOf($this->workspace, WorkspaceRole::from($role));

    $this->actingAs($user)->put('/workspace/settings', [
        'required' => true, 'channel_ids' => [], 'admins_bypass' => true, 'allow_self_approval' => false,
    ])->assertForbidden();
})->with(['editor', 'approver', 'client']);

it('rejects channels from another workspace', function () {
    $foreign = channelIn(User::factory()->withWorkspace()->create()->currentWorkspace);

    $this->actingAs($this->owner)->put('/workspace/settings', [
        'required' => true, 'channel_ids' => [$foreign->id], 'admins_bypass' => true, 'allow_self_approval' => false,
    ])->assertSessionHasErrors('channel_ids.0');
});
