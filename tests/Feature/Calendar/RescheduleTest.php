<?php

use App\Enums\PostStatus;
use App\Enums\PostTargetStatus;
use App\Enums\SocialProvider;
use App\Enums\WorkspaceRole;
use App\Models\PostTarget;
use App\Models\User;
use Carbon\CarbonImmutable;

beforeEach(function () {
    $this->travelTo(CarbonImmutable::parse('2027-03-01 00:00', 'UTC'));

    $this->user = User::factory()->withWorkspace()->create();
    $this->workspace = $this->user->currentWorkspace;
    $this->facebook = channelIn($this->workspace, SocialProvider::Facebook);
    $this->x = channelIn($this->workspace, SocialProvider::X);
});

it('stores the dropped wall-clock time as UTC', function (string $timezone, string $local, string $utc) {
    $post = postOn([$this->facebook], PostStatus::Scheduled, '2027-03-05 10:00:00');

    $this->actingAs($this->user)
        ->patch(route('posts.reschedule', $post), ['scheduled_at' => $local, 'timezone' => $timezone])
        ->assertSessionHasNoErrors()
        ->assertRedirect();

    $post = freshPost($post);
    expect($post->scheduled_at->format('Y-m-d H:i'))->toBe($utc)
        ->and($post->timezone)->toBe($timezone)
        ->and($post->status)->toBe(PostStatus::Scheduled);
})->with([
    'Dhaka' => ['Asia/Dhaka', '2027-03-10T09:00', '2027-03-10 03:00'],
    'New York before DST' => ['America/New_York', '2027-03-10T09:00', '2027-03-10 14:00'],
    'New York after DST' => ['America/New_York', '2027-03-20T09:00', '2027-03-20 13:00'],
]);

it('resets the targets but keeps channels and overrides', function () {
    $post = postOn([$this->facebook], PostStatus::Scheduled, '2027-03-05 10:00:00');
    PostTarget::factory()->for($post)->for($this->x)->create(['override_content' => 'Short for X', 'status' => PostTargetStatus::Failed, 'error' => 'old']);
    $oldIds = PostTarget::acrossWorkspaces()->pluck('id')->all();

    $this->actingAs($this->user)
        ->patch(route('posts.reschedule', $post), ['scheduled_at' => '2027-03-06T10:00', 'timezone' => 'UTC'])
        ->assertSessionHasNoErrors();

    $targets = PostTarget::acrossWorkspaces()->where('post_id', $post->id)->get()->keyBy('channel_id');
    expect($targets->keys()->sort()->values()->all())->toBe([$this->facebook->id, $this->x->id])
        ->and(array_intersect($targets->pluck('id')->all(), $oldIds))->toBe([])
        ->and($targets->every(fn ($t) => $t->status === PostTargetStatus::Pending && $t->error === null))->toBeTrue()
        ->and($targets[$this->x->id]->override_content)->toBe('Short for X');
});

it('makes a failed post scheduled again and keeps a draft a draft', function () {
    $failed = postOn([$this->facebook], PostStatus::Failed, '2027-02-20 10:00:00');
    $draft = postOn([$this->facebook], PostStatus::Draft, '2027-02-20 10:00:00');

    $this->actingAs($this->user)->patch(route('posts.reschedule', $failed), ['scheduled_at' => '2027-03-06T10:00', 'timezone' => 'UTC'])->assertSessionHasNoErrors();
    // A draft may also move into the past.
    $this->actingAs($this->user)->patch(route('posts.reschedule', $draft), ['scheduled_at' => '2027-02-01T10:00', 'timezone' => 'UTC'])->assertSessionHasNoErrors();

    expect(freshPost($failed)->status)->toBe(PostStatus::Scheduled)
        ->and(freshPost($draft)->status)->toBe(PostStatus::Draft)
        ->and(freshPost($draft)->scheduled_at->format('Y-m-d'))->toBe('2027-02-01');
});

it('rejects dragging a post that is publishing or published', function (PostStatus $status) {
    $post = postOn([$this->facebook], $status, '2027-02-28 23:58:00');
    $targetIds = PostTarget::acrossWorkspaces()->pluck('id')->all();

    $this->actingAs($this->user)
        ->patch(route('posts.reschedule', $post), ['scheduled_at' => '2027-03-06T10:00', 'timezone' => 'UTC'])
        ->assertSessionHasErrors('post');

    $post = freshPost($post);
    expect($post->status)->toBe($status)
        ->and($post->scheduled_at->format('Y-m-d H:i'))->toBe('2027-02-28 23:58')
        ->and(PostTarget::acrossWorkspaces()->pluck('id')->all())->toBe($targetIds);
})->with([PostStatus::Publishing, PostStatus::Published, PostStatus::PartiallyPublished]);

it('rejects a time in the past for a scheduled post', function () {
    $post = postOn([$this->facebook], PostStatus::Scheduled, '2027-03-05 10:00:00');

    $this->actingAs($this->user)
        ->patch(route('posts.reschedule', $post), ['scheduled_at' => '2027-02-27T10:00', 'timezone' => 'UTC'])
        ->assertSessionHasErrors('scheduled_at');

    expect(freshPost($post)->scheduled_at->format('Y-m-d H:i'))->toBe('2027-03-05 10:00');
});

it('validates the input', function (array $data, string $field) {
    $post = postOn([$this->facebook], PostStatus::Scheduled, '2027-03-05 10:00:00');

    $this->actingAs($this->user)
        ->patch(route('posts.reschedule', $post), $data)
        ->assertSessionHasErrors($field);
})->with([
    [['scheduled_at' => '2027-03-06 10:00', 'timezone' => 'UTC'], 'scheduled_at'],
    [['scheduled_at' => '2027-03-06T10:00', 'timezone' => 'Mars/Base'], 'timezone'],
]);

it('returns 404 for a post in another workspace', function () {
    $other = User::factory()->withWorkspace()->create();
    $foreign = postOn([channelIn($other->currentWorkspace)], PostStatus::Scheduled, '2027-03-05 10:00:00');

    $this->actingAs($this->user)
        ->patch(route('posts.reschedule', $foreign), ['scheduled_at' => '2027-03-06T10:00', 'timezone' => 'UTC'])
        ->assertNotFound();

    expect(freshPost($foreign)->scheduled_at->format('Y-m-d H:i'))->toBe('2027-03-05 10:00');
});

it('forbids roles that cannot edit content', function (WorkspaceRole $role) {
    $post = postOn([$this->facebook], PostStatus::Scheduled, '2027-03-05 10:00:00');

    $this->actingAs(memberOf($this->workspace, $role))
        ->patch(route('posts.reschedule', $post), ['scheduled_at' => '2027-03-06T10:00', 'timezone' => 'UTC'])
        ->assertForbidden();
})->with([WorkspaceRole::Approver, WorkspaceRole::Client]);
