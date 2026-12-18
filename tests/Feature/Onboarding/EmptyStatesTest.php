<?php

use App\Enums\PostStatus;
use App\Enums\WorkspaceRole;
use Illuminate\Support\Facades\Notification;
use Inertia\Testing\AssertableInertia as Assert;

beforeEach(function () {
    Notification::fake();
    [$this->workspace, $this->owner] = teamWorkspace('pro');
});

it('tells the posts page whether the workspace has any post at all', function () {
    $this->actingAs($this->owner)->get('/posts')
        ->assertInertia(fn (Assert $page) => $page->where('hasAnyPosts', false)->where('posts.data', []));

    postOn([channelIn($this->workspace)], PostStatus::Draft, null);

    // A filter that matches nothing is not the "first post" empty state.
    $this->actingAs($this->owner)->get('/posts?status=published')
        ->assertInertia(fn (Assert $page) => $page->where('hasAnyPosts', true));
});

it('counts only posts the member can see', function () {
    postOn([channelIn($this->workspace)], PostStatus::Draft, null);
    $client = memberOf($this->workspace, WorkspaceRole::Client);

    $this->actingAs($client)->get('/posts')
        ->assertInertia(fn (Assert $page) => $page->where('hasAnyPosts', false));
});

it('tells the calendar whether anything is scheduled and a channel exists', function () {
    $this->actingAs($this->owner)->get('/calendar')
        ->assertInertia(fn (Assert $page) => $page->where('hasScheduled', false)->where('hasChannels', false));

    $channel = channelIn($this->workspace);

    $this->actingAs($this->owner)->get('/calendar')
        ->assertInertia(fn (Assert $page) => $page->where('hasScheduled', false)->where('hasChannels', true));

    // Scheduled far outside the visible range still counts.
    postOn([$channel], PostStatus::Scheduled, now()->addMonths(6));

    $this->actingAs($this->owner)->get('/calendar')
        ->assertInertia(fn (Assert $page) => $page->where('hasScheduled', true));
});

it('tells the dashboard whether anything was ever published', function () {
    $channel = channelIn($this->workspace);

    $this->actingAs($this->owner)->get('/dashboard')
        ->assertInertia(fn (Assert $page) => $page->where('hasPublished', false));

    publishedTarget($channel, now()->subYear());

    $this->actingAs($this->owner)->get('/dashboard')
        ->assertInertia(fn (Assert $page) => $page->where('hasPublished', true));
});

it('never leaks another workspace’s data into the empty states', function () {
    [$other] = teamWorkspace('pro');
    $channel = channelIn($other);
    postOn([$channel], PostStatus::Scheduled, now()->addDay());
    publishedTarget($channel, now()->subDay());

    $this->actingAs($this->owner)->get('/posts')->assertInertia(fn (Assert $page) => $page->where('hasAnyPosts', false));
    $this->actingAs($this->owner)->get('/calendar')->assertInertia(fn (Assert $page) => $page
        ->where('hasScheduled', false)
        ->where('hasChannels', false));
    $this->actingAs($this->owner)->get('/dashboard')->assertInertia(fn (Assert $page) => $page->where('hasPublished', false));
});
