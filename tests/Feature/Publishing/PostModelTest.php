<?php

use App\Models\Channel;
use App\Models\Post;
use App\Models\PostTarget;
use App\Models\Workspace;
use App\Support\CurrentWorkspace;

it('refuses a target whose channel belongs to another workspace', function () {
    $post = Post::factory()->for(Workspace::factory())->create();
    $foreign = Channel::factory()->for(Workspace::factory())->create();

    PostTarget::factory()->for($post)->for($foreign)->create();
})->throws(LogicException::class, 'same workspace');

it('takes the workspace from the post when no workspace is current', function () {
    $workspace = Workspace::factory()->create();
    $post = Post::factory()->for($workspace)->create();
    $channel = Channel::factory()->for($workspace)->create();

    $target = $post->targets()->create(['channel_id' => $channel->id]);

    expect($target->workspace_id)->toBe($workspace->id);
});

it('scopes posts and targets to the current workspace', function () {
    $mine = Workspace::factory()->create();
    $theirs = Workspace::factory()->create();
    queuedTarget(Channel::factory()->for($mine)->create());
    queuedTarget(Channel::factory()->for($theirs)->create());

    app(CurrentWorkspace::class)->set($mine);

    expect(Post::count())->toBe(1)
        ->and(PostTarget::count())->toBe(1)
        ->and(Post::first()->workspace_id)->toBe($mine->id);

    app(CurrentWorkspace::class)->clear();

    expect(Post::count())->toBe(0)
        ->and(PostTarget::count())->toBe(0);
});
