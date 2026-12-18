<?php

use App\Enums\PostStatus;
use App\Enums\WorkspaceRole;
use App\Models\BrandProfile;
use App\Models\Workspace;
use App\Services\Onboarding\Onboarding;
use Illuminate\Support\Facades\Notification;
use Inertia\Testing\AssertableInertia as Assert;

beforeEach(function () {
    Notification::fake();
    [$this->workspace, $this->owner] = teamWorkspace('pro');
});

/**
 * @return array<string, bool> step key => done
 */
function onboardingSteps(Workspace $workspace): array
{
    $state = app(Onboarding::class)->state($workspace->fresh());

    return collect($state['steps'])->mapWithKeys(fn (array $s) => [$s['key'] => $s['done']])->all();
}

it('shows a new workspace the checklist with nothing done', function () {
    $this->actingAs($this->owner)->get('/dashboard')
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->where('onboarding.done', 0)
            ->where('onboarding.total', 5)
            ->where('onboarding.completed', false)
            ->where('onboarding.workspace_name', $this->workspace->name)
            ->where('onboarding.steps.0', ['key' => 'workspace', 'optional' => false, 'done' => false, 'skipped' => false])
            ->where('onboarding.steps.2', ['key' => 'brand', 'optional' => true, 'done' => false, 'skipped' => false])
            ->where('onboarding.steps.4', ['key' => 'invite', 'optional' => true, 'done' => false, 'skipped' => false]));
});

it('ticks the workspace step and saves the name and the user timezone', function () {
    $this->actingAs($this->owner)
        ->from('/dashboard')
        ->put('/onboarding/workspace', ['name' => '  Acme Social  ', 'timezone' => 'Asia/Dhaka'])
        ->assertRedirect('/dashboard');

    expect($this->workspace->fresh()->name)->toBe('Acme Social')
        ->and($this->owner->fresh()->timezone)->toBe('Asia/Dhaka')
        ->and(onboardingSteps($this->workspace)['workspace'])->toBeTrue();

    $this->actingAs($this->owner)->get('/dashboard')->assertInertia(fn (Assert $page) => $page
        ->where('onboarding.done', 1)
        ->where('onboarding.timezone', 'Asia/Dhaka')
        ->where('onboarding.workspace_name', 'Acme Social'));
});

it('refuses an invalid timezone or an empty name', function () {
    $this->actingAs($this->owner)
        ->putJson('/onboarding/workspace', ['name' => 'Acme', 'timezone' => 'Mars/Olympus'])
        ->assertUnprocessable()
        ->assertJsonValidationErrors('timezone');

    $this->actingAs($this->owner)
        ->putJson('/onboarding/workspace', ['name' => '', 'timezone' => 'UTC'])
        ->assertJsonValidationErrors('name');

    expect(onboardingSteps($this->workspace)['workspace'])->toBeFalse();
});

it('ticks the channel, brand, post and invite steps from the data', function () {
    $channel = channelIn($this->workspace);
    expect(onboardingSteps($this->workspace))->toMatchArray(['channel' => true, 'brand' => false, 'post' => false, 'invite' => false]);

    $this->actingAs($this->owner)->put('/workspace/settings/brand', ['voice' => 'Friendly', 'audience' => '', 'do_dont' => ''])->assertRedirect();
    postOn([$channel], PostStatus::Draft, null);
    expect(onboardingSteps($this->workspace))->toMatchArray(['brand' => true, 'post' => true, 'invite' => false]);

    invitationFor($this->workspace, 'new@example.com');
    expect(onboardingSteps($this->workspace)['invite'])->toBeTrue();
});

it('counts a second member as the invite step', function () {
    memberOf($this->workspace, WorkspaceRole::Editor);

    expect(onboardingSteps($this->workspace)['invite'])->toBeTrue();
});

it('does not count an empty brand profile', function () {
    $this->actingAs($this->owner)->put('/workspace/settings/brand', ['voice' => ' ', 'audience' => '', 'do_dont' => ''])->assertRedirect();
    expect(BrandProfile::acrossWorkspaces()->where('workspace_id', $this->workspace->id)->exists())->toBeTrue();

    expect(onboardingSteps($this->workspace)['brand'])->toBeFalse();
});

it('keeps a tick when its data is deleted later', function () {
    $channel = channelIn($this->workspace);
    expect(onboardingSteps($this->workspace)['channel'])->toBeTrue();

    $channel->delete();

    expect(onboardingSteps($this->workspace)['channel'])->toBeTrue()
        ->and($this->workspace->fresh()->onboarding['steps'])->toHaveKey('channel');
});

it('never ticks a step from another workspace', function () {
    [$other] = teamWorkspace('pro');
    $channel = channelIn($other);
    postOn([$channel], PostStatus::Draft, null);
    memberOf($other, WorkspaceRole::Editor);

    expect(onboardingSteps($this->workspace))->toMatchArray(['channel' => false, 'post' => false, 'invite' => false])
        ->and(onboardingSteps($other))->toMatchArray(['channel' => true, 'post' => true, 'invite' => true]);
});

it('skips only the optional steps', function () {
    $this->actingAs($this->owner)->post('/onboarding/steps/brand/skip')->assertRedirect();
    $this->actingAs($this->owner)->post('/onboarding/steps/invite/skip')->assertRedirect();

    $this->actingAs($this->owner)->postJson('/onboarding/steps/channel/skip')->assertUnprocessable();
    $this->actingAs($this->owner)->postJson('/onboarding/steps/post/skip')->assertUnprocessable();
    $this->actingAs($this->owner)->postJson('/onboarding/steps/nope/skip')->assertUnprocessable();

    $this->actingAs($this->owner)->get('/dashboard')->assertInertia(fn (Assert $page) => $page
        ->where('onboarding.steps.1.skipped', false)
        ->where('onboarding.steps.2.skipped', true)
        ->where('onboarding.steps.4.skipped', true)
        ->where('onboarding.completed', false));
});

it('hides the checklist once dismissed', function () {
    $this->actingAs($this->owner)->from('/dashboard')->post('/onboarding/dismiss')->assertRedirect('/dashboard');

    expect($this->workspace->fresh()->onboarding['dismissed_at'])->not->toBeNull();

    $this->actingAs($this->owner)->get('/dashboard')->assertInertia(fn (Assert $page) => $page->where('onboarding', null));
});

it('hides the checklist once every step is done or skipped', function () {
    $this->actingAs($this->owner)->put('/onboarding/workspace', ['name' => 'Acme', 'timezone' => 'UTC']);
    $channel = channelIn($this->workspace);
    postOn([$channel], PostStatus::Draft, null);
    $this->actingAs($this->owner)->post('/onboarding/steps/brand/skip');

    $this->actingAs($this->owner)->get('/dashboard')->assertInertia(fn (Assert $page) => $page
        ->where('onboarding.done', 3)
        ->where('onboarding.completed', false));

    $this->actingAs($this->owner)->post('/onboarding/steps/invite/skip');

    $this->actingAs($this->owner)->get('/dashboard')->assertInertia(fn (Assert $page) => $page->where('onboarding', null));
    expect(app(Onboarding::class)->state($this->workspace->fresh())['completed'])->toBeTrue();
});

it('shows the checklist to admins too', function () {
    $admin = memberOf($this->workspace, WorkspaceRole::Admin);

    $this->actingAs($admin)->get('/dashboard')->assertInertia(fn (Assert $page) => $page->has('onboarding.steps', 5));
    $this->actingAs($admin)->post('/onboarding/steps/brand/skip')->assertRedirect();
});

it('hides the checklist from, and refuses its actions to, members who cannot manage settings', function (WorkspaceRole $role) {
    $member = memberOf($this->workspace, $role);

    $this->actingAs($member)->get('/dashboard')->assertInertia(fn (Assert $page) => $page->where('onboarding', null));
    $this->actingAs($member)->put('/onboarding/workspace', ['name' => 'Hijack', 'timezone' => 'UTC'])->assertForbidden();
    $this->actingAs($member)->post('/onboarding/steps/brand/skip')->assertForbidden();
    $this->actingAs($member)->post('/onboarding/dismiss')->assertForbidden();

    expect($this->workspace->fresh()->name)->not->toBe('Hijack')
        ->and($this->workspace->fresh()->onboarding['dismissed_at'] ?? null)->toBeNull();
})->with([WorkspaceRole::Editor, WorkspaceRole::Client]);

it('changes only the current workspace', function () {
    [$other, $otherOwner] = teamWorkspace('pro');
    $other->addMember($this->owner, WorkspaceRole::Owner);

    $this->actingAs($this->owner)->post('/onboarding/dismiss');

    expect($this->workspace->fresh()->onboarding['dismissed_at'] ?? null)->not->toBeNull()
        ->and($other->fresh()->onboarding['dismissed_at'] ?? null)->toBeNull();
});

it('lists the steps still to do for the tips email', function () {
    channelIn($this->workspace);
    app(Onboarding::class)->skip($this->workspace, Onboarding::BRAND);

    expect(app(Onboarding::class)->remaining($this->workspace->fresh()))->toBe(['workspace', 'post', 'invite']);
});
