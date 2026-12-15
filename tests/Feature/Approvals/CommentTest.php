<?php

use App\Enums\PostStatus;
use App\Enums\SocialProvider;
use App\Enums\WorkspaceRole;
use App\Events\PostCommented;
use App\Models\PostComment;
use App\Models\User;
use Illuminate\Support\Facades\Event;
use Inertia\Testing\AssertableInertia as Assert;

beforeEach(function () {
    $this->owner = User::factory()->withWorkspace()->create();
    $this->workspace = $this->owner->currentWorkspace;
    $this->facebook = channelIn($this->workspace, SocialProvider::Facebook);
    $this->editor = memberOf($this->workspace, WorkspaceRole::Editor);
    $this->post = postOn([$this->facebook], PostStatus::Draft, null);
});

it('adds a comment to the thread and fires PostCommented', function () {
    Event::fake([PostCommented::class]);

    $this->actingAs($this->editor)
        ->post(route('posts.comments.store', $this->post), ['body' => '  Can we add the menu link?  ', 'internal' => true])
        ->assertSessionHasNoErrors()
        ->assertRedirect();

    $comment = PostComment::acrossWorkspaces()->sole();
    expect($comment->body)->toBe('Can we add the menu link?')
        ->and($comment->internal)->toBeTrue()
        ->and($comment->user_id)->toBe($this->editor->id)
        ->and($comment->workspace_id)->toBe($this->workspace->id);

    Event::assertDispatched(PostCommented::class, fn ($e) => $e->comment->is($comment));
});

it('requires a comment body', function () {
    $this->actingAs($this->editor)
        ->post(route('posts.comments.store', $this->post), ['body' => ''])
        ->assertSessionHasErrors('body');

    expect(PostComment::acrossWorkspaces()->count())->toBe(0);
});

it('shows the thread in the composer', function () {
    $this->actingAs($this->editor)->post(route('posts.comments.store', $this->post), ['body' => 'First']);

    $this->actingAs($this->owner)->get(route('posts.edit', $this->post))
        ->assertInertia(fn (Assert $page) => $page
            ->has('thread', 1)
            ->where('thread.0.body', 'First')
            ->where('thread.0.user', $this->editor->name));
});
