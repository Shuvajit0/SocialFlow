<?php

use App\Enums\AgentRunStatus;
use App\Enums\PostStatus;
use App\Enums\PostTargetStatus;
use App\Enums\SocialProvider;
use App\Enums\WorkspaceRole;
use App\Models\AgentRun;
use App\Models\Post;
use App\Models\PostTarget;
use App\Notifications\MissedWhileSuspendedNotification;
use App\Services\Posts\PostDispatcher;
use Illuminate\Support\Facades\Notification;
use Inertia\Testing\AssertableInertia as Assert;

beforeEach(function () {
    Notification::fake();
    $this->admin = superAdmin();
    [$this->workspace, $this->owner] = teamWorkspace('pro');
    $this->channel = channelIn($this->workspace, SocialProvider::Facebook);
    fakeState()->reset();
});

function suspendWorkspace(): void
{
    test()->actingAs(test()->admin)->post(route('admin.workspaces.suspend', test()->workspace), ['reason' => 'Spam complaints'])->assertRedirect();
}

function unsuspendWorkspace(): void
{
    test()->actingAs(test()->admin)->post(route('admin.workspaces.unsuspend', test()->workspace), ['reason' => 'Owner cleaned up'])->assertRedirect();
}

it('leaves due posts scheduled instead of dispatching them', function () {
    $post = postOn([$this->channel], PostStatus::Scheduled, now()->subMinute());
    suspendWorkspace();

    expect(app(PostDispatcher::class)->dispatch($post))->toBe(0);
    $this->artisan('posts:dispatch-due')->assertSuccessful();

    expect(freshPost($post)->status)->toBe(PostStatus::Scheduled)
        ->and(fakeState()->publishCount())->toBe(0);
});

it('never calls the platform for a job queued before the suspension', function () {
    $target = queuedTarget($this->channel);
    suspendWorkspace();

    runPublishJob($target);

    expect(fakeState()->publishCount())->toBe(0)
        ->and(freshTarget($target)->status)->toBe(PostTargetStatus::Pending)
        ->and(freshTarget($target)->locked_at)->toBeNull()
        ->and(Post::acrossWorkspaces()->findOrFail($target->post_id)->status)->toBe(PostStatus::Scheduled);

    // After unsuspend, the dispatcher picks it up again (it is not overdue).
    unsuspendWorkspace();
    $this->artisan('posts:dispatch-due')->assertSuccessful();

    expect(fakeState()->publishCount())->toBe(1)
        ->and(freshTarget($target)->status)->toBe(PostTargetStatus::Published);
});

it('turns the agent off: no new runs, running runs stop', function () {
    $run = AgentRun::factory()->create(['workspace_id' => $this->workspace->id, 'user_id' => $this->owner->id, 'status' => AgentRunStatus::Running]);

    suspendWorkspace();

    $run = AgentRun::acrossWorkspaces()->find($run->id);
    expect($run->status)->toBe(AgentRunStatus::Cancelled)
        ->and($run->stop_reason)->toBe(AgentRun::STOP_SUSPENDED);

    $this->actingAs($this->owner)->post('/agent/runs', ['goal' => 'More posts', 'requested_posts' => 1])->assertStatus(423);
});

it('refuses scheduling, publish now and approving, but keeps drafts and data', function () {
    $editor = memberOf($this->workspace, WorkspaceRole::Editor);
    requireApproval($this->workspace);
    $pending = pendingPost([$this->channel], $editor);
    $scheduled = postOn([$this->channel], PostStatus::Scheduled, now()->addDay());

    suspendWorkspace();

    $this->actingAs($this->owner)->post('/posts', postPayload([$this->channel]))->assertSessionHasErrors('action');
    $this->actingAs($this->owner)->post('/posts', postPayload([$this->channel], ['action' => 'publish_now']))->assertSessionHasErrors('action');
    $this->actingAs($this->owner)->postJson(route('posts.approve', $pending), ['post_version' => freshPost($pending)->version()])->assertStatus(422);
    $this->actingAs($this->owner)->patch(route('posts.reschedule', $scheduled), ['scheduled_at' => now()->addDays(2)->format('Y-m-d\TH:i'), 'timezone' => 'UTC'])->assertSessionHasErrors();

    // A draft is fine.
    $this->actingAs($this->owner)->post('/posts', postPayload([$this->channel], ['action' => 'draft']))->assertSessionHasNoErrors();

    expect(freshPost($pending)->status)->toBe(PostStatus::PendingApproval)
        ->and(freshPost($scheduled)->status)->toBe(PostStatus::Scheduled);

    $this->actingAs($this->owner)->get('/dashboard')->assertInertia(fn (Assert $page) => $page->where('workspaceSuspended', true));
});

it('sends long-overdue posts back to draft on unsuspend and tells the owner', function () {
    $stale = postOn([$this->channel], PostStatus::Scheduled, now()->addHour());
    $late = postOn([$this->channel], PostStatus::Scheduled, now()->addHours(6));
    $future = postOn([$this->channel], PostStatus::Scheduled, now()->addDays(3));

    suspendWorkspace();
    $this->travel(8)->hours(); // $stale is 7h overdue, $late 2h

    unsuspendWorkspace();

    expect(freshPost($stale)->status)->toBe(PostStatus::Draft)
        ->and(freshPost($late)->status)->toBe(PostStatus::Scheduled)
        ->and(freshPost($future)->status)->toBe(PostStatus::Scheduled)
        ->and(auditRows('workspace.unsuspend')->sole()->metadata)->toBe(['posts_to_draft' => 1]);

    Notification::assertSentTo($this->owner, MissedWhileSuspendedNotification::class, fn ($n) => $n->count === 1 && $n->workspaceId === $this->workspace->id);

    $this->artisan('posts:dispatch-due')->assertSuccessful();
    expect(freshPost($late)->status)->toBe(PostStatus::Published)
        ->and(freshPost($stale)->status)->toBe(PostStatus::Draft)
        ->and(fakeState()->publishCount())->toBe(1);

    $this->travel(3)->days();
    $this->artisan('posts:dispatch-due');
    expect(freshPost($future)->status)->toBe(PostStatus::Published);
});

it('sends no notification when nothing was missed', function () {
    suspendWorkspace();
    unsuspendWorkspace();

    Notification::assertNothingSentTo($this->owner);
    expect($this->workspace->fresh()->suspended_at)->toBeNull();
});

it('uses the configured stale window', function () {
    config(['admin.stale_after_hours' => 1]);
    $post = postOn([$this->channel], PostStatus::Scheduled, now()->addMinutes(10));

    suspendWorkspace();
    $this->travel(2)->hours();
    unsuspendWorkspace();

    expect(freshPost($post)->status)->toBe(PostStatus::Draft);
});

it('does not suspend twice', function () {
    suspendWorkspace();

    $this->actingAs($this->admin)->postJson(route('admin.workspaces.suspend', $this->workspace), ['reason' => 'Again please'])->assertStatus(422);
    expect(auditRows('workspace.suspend'))->toHaveCount(1);
});

it('keeps other workspaces publishing', function () {
    [$other] = teamWorkspace('pro');
    $otherPost = postOn([channelIn($other)], PostStatus::Scheduled, now()->subMinute());
    suspendWorkspace();

    $this->artisan('posts:dispatch-due');

    expect(freshPost($otherPost)->status)->toBe(PostStatus::Published)
        ->and(PostTarget::acrossWorkspaces()->where('post_id', $otherPost->id)->value('status'))->toBe(PostTargetStatus::Published);
});
