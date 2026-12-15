<?php

use App\Enums\PostStatus;
use App\Enums\SocialProvider;
use App\Models\Post;
use App\Models\PostTarget;
use App\Models\User;
use Inertia\Testing\AssertableInertia as Assert;

beforeEach(function () {
    $this->user = User::factory()->withWorkspace()->create();
    $this->workspace = $this->user->currentWorkspace;
    $this->x = channelIn($this->workspace, SocialProvider::X);
    $this->facebook = channelIn($this->workspace, SocialProvider::Facebook);

    $make = function (PostStatus $status, array $channels) {
        $post = Post::factory()->create(['workspace_id' => $this->workspace->id, 'status' => $status, 'scheduled_at' => now()->addDay()]);
        foreach ($channels as $channel) {
            PostTarget::factory()->for($post)->for($channel)->create();
        }

        return $post;
    };

    $this->draft = $make(PostStatus::Draft, [$this->x]);
    $this->scheduled = $make(PostStatus::Scheduled, [$this->x, $this->facebook]);
    $this->publishing = $make(PostStatus::Publishing, [$this->facebook]);
    $this->published = $make(PostStatus::Published, [$this->facebook]);
    $this->failed = $make(PostStatus::Failed, [$this->x]);
    $this->partial = $make(PostStatus::PartiallyPublished, [$this->x, $this->facebook]);

    // Another workspace's post must never show up.
    Post::factory()->create(['status' => PostStatus::Draft]);
});

it('lists every post of the workspace with tab counts', function () {
    $this->actingAs($this->user)
        ->get(route('posts.index'))
        ->assertInertia(fn (Assert $page) => $page
            ->component('posts/index')
            ->where('tab', 'all')
            ->has('posts.data', 6)
            ->where('tabs', fn ($tabs) => collect($tabs)->pluck('count', 'key')->all() === [
                'all' => 6, 'draft' => 1, 'pending_approval' => 0, 'scheduled' => 2, 'published' => 1, 'failed' => 1, 'partially_published' => 1,
            ]));
});

it('filters by status tab', function (string $tab, string $expected) {
    $this->actingAs($this->user)
        ->get(route('posts.index', ['tab' => $tab]))
        ->assertInertia(fn (Assert $page) => $page
            ->where('posts.data', fn ($posts) => collect($posts)->pluck('id')->sort()->values()->all()
                === collect(explode(',', $expected))->map(fn ($name) => $this->{$name}->id)->sort()->values()->all()));
})->with([
    ['draft', 'draft'],
    ['scheduled', 'scheduled,publishing'],
    ['published', 'published'],
    ['failed', 'failed'],
    ['partially_published', 'partial'],
]);

it('filters by channel', function () {
    $this->actingAs($this->user)
        ->get(route('posts.index', ['channel' => $this->facebook->id, 'tab' => 'scheduled']))
        ->assertInertia(fn (Assert $page) => $page
            ->where('channel', $this->facebook->id)
            ->where('posts.data', fn ($posts) => collect($posts)->pluck('id')->sort()->values()->all()
                === collect([$this->scheduled->id, $this->publishing->id])->sort()->values()->all()));
});

it('marks posts that can no longer be edited', function () {
    $this->actingAs($this->user)
        ->get(route('posts.index'))
        ->assertInertia(fn (Assert $page) => $page->where('posts.data', function ($posts) {
            $editable = collect($posts)->pluck('editable', 'id');

            return $editable[$this->draft->id] === true
                && $editable[$this->scheduled->id] === true
                && $editable[$this->publishing->id] === false
                && $editable[$this->published->id] === false;
        }));
});
