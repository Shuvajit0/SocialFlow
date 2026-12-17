<?php

use App\Enums\SocialProvider;
use App\Enums\WorkspaceRole;
use App\Models\Channel;
use App\Models\Media;
use App\Models\Post;
use App\Models\PostTarget;
use App\Models\User;
use App\Models\Workspace;
use App\Notifications\BillingNotification;
use App\Notifications\WorkspaceDeletedNotification;
use App\Services\Billing\FakeBillingGateway;
use App\Support\CurrentWorkspace;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Storage;

beforeEach(function () {
    Storage::fake('local');
    config(['media.disk' => 'local']);

    [$workspace, $this->owner] = teamWorkspace('pro');
    $this->workspace = subscribeVia(billingCustomer($workspace), 'price_pro_monthly');
    $this->owner->switchWorkspace($this->workspace);

    // Content in the workspace being deleted.
    app(CurrentWorkspace::class)->runAs($this->workspace, function () {
        $this->channel = channelIn($this->workspace, SocialProvider::Facebook, ['avatar_path' => "avatars/{$this->workspace->id}/1-a.webp"]);
        Storage::disk('local')->put($this->channel->avatar_path, 'webp');

        $this->media = storedMedia($this->workspace);
        Storage::disk('local')->put('variants/thumb.webp', 'thumb');
        $this->media->forceFill(['variants' => ['thumb' => ['path' => 'variants/thumb.webp']]])->save();

        $this->post = publishingPost([$this->channel]);
        $this->post->media()->attach($this->media->id, ['order' => 0]);
    });

    $this->owner->notify(new BillingNotification($this->workspace->id, $this->workspace->name, BillingNotification::PAYMENT_FAILED));

    // A second workspace that must stay untouched.
    [$this->other, $otherOwner] = teamWorkspace('pro');
    $this->other->addMember($this->owner, WorkspaceRole::Editor);
    app(CurrentWorkspace::class)->runAs($this->other, function () {
        $this->otherChannel = channelIn($this->other);
        $this->otherMedia = storedMedia($this->other);
        publishingPost([$this->otherChannel]);
    });
});

function deleteWorkspace(User $user, array $data)
{
    return test()->actingAs($user)->from('/workspace/settings')->delete(route('workspace.destroy'), $data);
}

it('deletes the workspace, its rows, its files and its subscription', function () {
    Notification::fake();
    $originalPath = $this->media->path;

    deleteWorkspace($this->owner, ['password' => 'password', 'name' => $this->workspace->name])
        ->assertRedirect(route('dashboard'));

    expect(Workspace::find($this->workspace->id))->toBeNull()
        ->and(Channel::acrossWorkspaces()->where('workspace_id', $this->workspace->id)->exists())->toBeFalse()
        ->and(Post::acrossWorkspaces()->where('workspace_id', $this->workspace->id)->exists())->toBeFalse()
        ->and(PostTarget::query()->where('post_id', $this->post->id)->exists())->toBeFalse()
        ->and(Media::acrossWorkspaces()->withTrashed()->where('workspace_id', $this->workspace->id)->exists())->toBeFalse()
        ->and(DB::table('notifications')->where('workspace_id', $this->workspace->id)->exists())->toBeFalse()
        ->and(DB::table('workspace_user')->where('workspace_id', $this->workspace->id)->exists())->toBeFalse();

    Storage::disk('local')->assertMissing($originalPath);
    Storage::disk('local')->assertMissing('variants/thumb.webp');
    Storage::disk('local')->assertMissing("avatars/{$this->workspace->id}/1-a.webp");

    // Subscription cancelled at once, not at period end.
    expect(app(FakeBillingGateway::class)->cancelled)->toBe([$this->workspace->id])
        ->and(DB::table('subscriptions')->where('workspace_id', $this->workspace->id)->exists())->toBeFalse();

    // The other workspace is untouched, and the owner lands there.
    expect(Channel::acrossWorkspaces()->where('workspace_id', $this->other->id)->count())->toBe(1)
        ->and(Post::acrossWorkspaces()->where('workspace_id', $this->other->id)->count())->toBe(1)
        ->and($this->owner->fresh()->current_workspace_id)->toBe($this->other->id);
    Storage::disk('local')->assertExists($this->otherMedia->path);

    Notification::assertSentTo($this->owner, WorkspaceDeletedNotification::class);
});

it('sends the owner to create a workspace when it was their last one', function () {
    $this->other->users()->detach($this->owner->id);

    deleteWorkspace($this->owner, ['password' => 'password', 'name' => $this->workspace->name])
        ->assertRedirect(route('workspaces.create'));
});

it('needs the password and the exact workspace name', function (array $data, string $error) {
    if ($data['name'] === '{upper}') {
        $data['name'] = strtoupper($this->workspace->name);
    }

    deleteWorkspace($this->owner, $data)->assertSessionHasErrors($error);

    expect(Workspace::find($this->workspace->id))->not->toBeNull();
    Storage::disk('local')->assertExists($this->media->path);
    expect(app(FakeBillingGateway::class)->cancelled)->toBe([]);
})->with([
    'wrong password' => [['password' => 'nope', 'name' => ''], 'password'],
    'wrong name' => [['password' => 'password', 'name' => 'something else'], 'name'],
    'name in other case' => [['password' => 'password', 'name' => '{upper}'], 'name'],
]);

it('lets only the billing owner delete', function (WorkspaceRole $role) {
    $member = memberOf($this->workspace, $role);

    deleteWorkspace($member, ['password' => 'password', 'name' => $this->workspace->name])->assertForbidden();

    expect(Workspace::find($this->workspace->id))->not->toBeNull();
})->with([WorkspaceRole::Owner, WorkspaceRole::Admin, WorkspaceRole::Editor]);
