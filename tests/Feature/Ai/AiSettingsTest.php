<?php

use App\Enums\WorkspaceRole;
use App\Models\BrandProfile;
use App\Support\AiSettings;
use App\Support\ApprovalSettings;
use Inertia\Testing\AssertableInertia as Assert;

beforeEach(function () {
    [$this->workspace, $this->owner] = teamWorkspace('starter');
});

it('shows the brand profile, AI toggle and AI credits in settings', function () {
    $this->actingAs($this->owner)->get('/workspace/settings')
        ->assertInertia(fn (Assert $page) => $page
            ->component('workspace-settings/index')
            ->where('brand', ['voice' => '', 'audience' => '', 'do_dont' => ''])
            ->where('ai', ['enabled' => true])
            ->where('plan.name', 'starter')
            ->where('plan.credits.limit', 500)
            ->where('plan.credits.remaining', 500));
});

it('lets owners and admins save the brand profile', function (string $role) {
    $user = $role === 'owner' ? $this->owner : memberOf($this->workspace, WorkspaceRole::Admin);

    $this->actingAs($user)->put('/workspace/settings/brand', [
        'voice' => ' Warm, playful ',
        'audience' => 'Families in Dhaka',
        'do_dont' => '',
    ])->assertSessionHasNoErrors()->assertRedirect();

    $this->actingAs($user)->put('/workspace/settings/brand', [
        'voice' => 'Warm', 'audience' => 'Families', 'do_dont' => 'No slang',
    ])->assertSessionHasNoErrors();

    $profile = BrandProfile::acrossWorkspaces()->sole();
    expect($profile->workspace_id)->toBe($this->workspace->id)
        ->and($profile->voice)->toBe('Warm')
        ->and($profile->do_dont)->toBe('No slang');
})->with(['owner', 'admin']);

it('trims and nulls blank brand fields', function () {
    $this->actingAs($this->owner)->put('/workspace/settings/brand', ['voice' => ' Warm ', 'audience' => '', 'do_dont' => null]);

    $profile = BrandProfile::acrossWorkspaces()->sole();
    expect($profile->voice)->toBe('Warm')->and($profile->audience)->toBeNull();
});

it('limits brand field length', function () {
    $this->actingAs($this->owner)->put('/workspace/settings/brand', ['voice' => str_repeat('a', 2001)])
        ->assertSessionHasErrors('voice');
});

it('forbids other roles from changing the brand profile and AI setting', function (string $role) {
    $user = memberOf($this->workspace, WorkspaceRole::from($role));

    $this->actingAs($user)->put('/workspace/settings/brand', ['voice' => 'x'])->assertForbidden();
    $this->actingAs($user)->put('/workspace/settings/ai', ['enabled' => false])->assertForbidden();

    expect(BrandProfile::acrossWorkspaces()->count())->toBe(0)
        ->and(AiSettings::fromWorkspace($this->workspace->fresh())->enabled)->toBeTrue();
})->with(['editor', 'approver', 'client']);

it('lets admins turn AI features off and on, keeping other settings', function () {
    requireApproval($this->workspace);
    $admin = memberOf($this->workspace, WorkspaceRole::Admin);

    $this->actingAs($admin)->put('/workspace/settings/ai', ['enabled' => false])->assertSessionHasNoErrors();
    expect(AiSettings::fromWorkspace($this->workspace->fresh())->enabled)->toBeFalse()
        ->and(ApprovalSettings::fromWorkspace($this->workspace->fresh())->required)->toBeTrue();

    $editor = memberOf($this->workspace, WorkspaceRole::Editor);
    $this->actingAs($editor)->postJson('/ai/compose', ['action' => 'caption', 'brief' => 'x'])->assertForbidden();

    $this->actingAs($admin)->put('/workspace/settings/ai', ['enabled' => true]);
    $this->actingAs($editor)->postJson('/ai/compose', ['action' => 'caption', 'brief' => 'x'])->assertOk();
});
