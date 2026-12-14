<?php

use App\Enums\WorkspaceRole;
use App\Models\Channel;
use App\Models\User;
use App\Models\Workspace;
use App\Support\CurrentWorkspace;
use Illuminate\Support\Facades\Route;

beforeEach(function () {
    $this->a = Workspace::factory()->create();
    $this->b = Workspace::factory()->create();

    // Created with no current workspace, so the explicit workspace_id is kept.
    $this->channelA = Channel::factory()->for($this->a)->create();
    $this->channelB = Channel::factory()->for($this->b)->create();

    $this->current = app(CurrentWorkspace::class);
});

it('only shows the current workspace\'s channels', function () {
    $this->current->set($this->a);

    expect(Channel::pluck('id')->all())->toBe([$this->channelA->id])
        ->and(Channel::find($this->channelB->id))->toBeNull()
        ->and(Channel::whereKey($this->channelB->id)->exists())->toBeFalse();
});

it('returns no rows at all when there is no current workspace (fail-closed)', function () {
    expect($this->current->has())->toBeFalse()
        ->and(Channel::all())->toBeEmpty()
        ->and(Channel::count())->toBe(0)
        ->and(Channel::find($this->channelA->id))->toBeNull()
        ->and($this->a->channels()->count())->toBe(0);
});

it('can opt out explicitly with acrossWorkspaces()', function () {
    expect(Channel::acrossWorkspaces()->pluck('id')->all())
        ->toEqualCanonicalizing([$this->channelA->id, $this->channelB->id]);

    $this->current->set($this->a);

    expect(Channel::acrossWorkspaces()->count())->toBe(2);
});

it('forces the current workspace on create, ignoring a workspace_id in the input', function () {
    $this->current->set($this->a);

    // Mass assignment: workspace_id is not fillable, so it is dropped.
    $viaFill = Channel::create([
        'workspace_id' => $this->b->id,
        'provider' => 'facebook',
        'external_id' => 'fill-1',
        'name' => 'Sneaky',
        'access_token' => 'token',
    ]);

    // Even an explicit assignment is overwritten.
    $viaAssign = new Channel([
        'provider' => 'facebook',
        'external_id' => 'assign-1',
        'name' => 'Sneaky 2',
        'access_token' => 'token',
    ]);
    $viaAssign->workspace_id = $this->b->id;
    $viaAssign->save();

    // And so is a factory / relation that points at another workspace.
    $viaFactory = Channel::factory()->for($this->b)->create();

    expect($viaFill->fresh()->workspace_id)->toBe($this->a->id)
        ->and($viaAssign->fresh()->workspace_id)->toBe($this->a->id)
        ->and($viaFactory->fresh()->workspace_id)->toBe($this->a->id)
        ->and(Channel::acrossWorkspaces()->where('workspace_id', $this->b->id)->count())->toBe(1);
});

it('does not allow workspace_id to be mass assigned', function () {
    expect((new Channel)->isFillable('workspace_id'))->toBeFalse();
});

it('refuses to create a channel with no workspace at all', function () {
    Channel::create([
        'provider' => 'facebook',
        'external_id' => 'orphan',
        'name' => 'Orphan',
        'access_token' => 'token',
    ]);
})->throws(LogicException::class);

it('restores the previous workspace after runAs()', function () {
    $this->current->set($this->a);

    $ids = $this->current->runAs($this->b, fn () => Channel::pluck('id')->all());

    expect($ids)->toBe([$this->channelB->id])
        ->and($this->current->id())->toBe($this->a->id);
});

it('does not leak another workspace\'s channels to a user who is not a member of it', function () {
    Route::middleware(['web', 'auth', 'workspace'])
        ->get('/_test/channels', fn () => Channel::pluck('id'));

    $user = User::factory()->create();
    $this->a->addMember($user, WorkspaceRole::Editor);

    // The user points at workspace B but is not a member of it.
    $user->forceFill(['current_workspace_id' => $this->b->id])->save();

    $this->actingAs($user)
        ->getJson('/_test/channels')
        ->assertOk()
        ->assertExactJson([$this->channelA->id]);

    expect($user->fresh()->current_workspace_id)->toBe($this->a->id);
});
