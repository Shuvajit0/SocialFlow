<?php

use App\Enums\NotificationType;
use App\Enums\PostStatus;
use App\Enums\PostTargetStatus;
use App\Enums\SocialProvider;
use App\Enums\WorkspaceRole;
use App\Events\ChannelNeedsReconnect;
use App\Events\MediaExpiringSoon;
use App\Events\PostPublishFailed;
use App\Events\PostTargetNeedsAttention;
use App\Models\PostTarget;
use App\Models\User;
use App\Notifications\ChannelNeedsReconnectNotification;
use App\Notifications\Channels\WorkspaceDatabaseChannel;
use App\Notifications\MediaExpiringDigestNotification;
use App\Notifications\PostApprovedNotification;
use App\Notifications\PostCommentedNotification;
use App\Notifications\PostRejectedNotification;
use App\Notifications\PostSubmittedForApprovalNotification;
use App\Notifications\PublishNeedsAttentionNotification;
use App\Services\Workspaces\WorkspaceMembers;
use App\Support\CurrentWorkspace;
use App\Support\NotificationPreferences;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Notification;

beforeEach(function () {
    $this->owner = User::factory()->withWorkspace()->create();
    $this->workspace = $this->owner->currentWorkspace;
    $this->facebook = channelIn($this->workspace, SocialProvider::Facebook);
    $this->admin = memberOf($this->workspace, WorkspaceRole::Admin);
    $this->approver = memberOf($this->workspace, WorkspaceRole::Approver);
    $this->editor = memberOf($this->workspace, WorkspaceRole::Editor);
    $this->editor2 = memberOf($this->workspace, WorkspaceRole::Editor);
    $this->client = memberOf($this->workspace, WorkspaceRole::Client);
    $this->everyone = fn () => [$this->owner, $this->admin, $this->approver, $this->editor, $this->editor2, $this->client];

    Notification::fake();
});

/**
 * Assert exactly these users (of the six members) got the notification.
 *
 * @param  array<int, User>  $expected
 */
function assertOnlySentTo(array $everyone, array $expected, string $class): void
{
    $ids = array_map(fn (User $u) => $u->id, $expected);

    foreach ($everyone as $user) {
        in_array($user->id, $ids, true)
            ? Notification::assertSentTo($user, $class)
            : Notification::assertNotSentTo($user, $class);
    }
}

function commentOn($post, User $user, string $body = 'Looks good', bool $internal = false)
{
    return test()->actingAs($user)->post(route('posts.comments.store', $post), ['body' => $body, 'internal' => $internal]);
}

it('asks owners, admins and approvers (not the submitter, editors or clients) to approve', function () {
    requireApproval($this->workspace);

    $this->actingAs($this->editor)
        ->post(route('posts.store'), postPayload([$this->facebook]))
        ->assertSessionHasNoErrors();

    assertOnlySentTo(($this->everyone)(), [$this->owner, $this->admin, $this->approver], PostSubmittedForApprovalNotification::class);

    Notification::assertSentTo($this->approver, PostSubmittedForApprovalNotification::class, function ($n, $channels, $user) {
        $data = $n->toArray($user);

        return $data['workspace_id'] === $this->workspace->id
            && $data['workspace_name'] === $this->workspace->name
            && $data['url'] === '/approvals'
            && $data['actor_name'] === $this->editor->name;
    });
});

it('never asks the submitter, even with self-approval on', function () {
    requireApproval($this->workspace, adminsBypass: false, allowSelfApproval: true);

    $this->actingAs($this->admin)
        ->post(route('posts.store'), postPayload([$this->facebook]))
        ->assertSessionHasNoErrors();

    assertOnlySentTo(($this->everyone)(), [$this->owner, $this->approver], PostSubmittedForApprovalNotification::class);
});

it('tells the submitter when the post is approved', function () {
    requireApproval($this->workspace);
    $post = pendingPost([$this->facebook], $this->editor);

    $this->actingAs($this->approver)
        ->postJson(route('posts.approve', $post), ['post_version' => $post->fresh()->version()])
        ->assertSuccessful();

    assertOnlySentTo(($this->everyone)(), [$this->editor], PostApprovedNotification::class);
});

it('tells the submitter when the post is rejected, with the comment', function () {
    requireApproval($this->workspace);
    $post = pendingPost([$this->facebook], $this->editor);

    $this->actingAs($this->approver)
        ->postJson(route('posts.reject', $post), ['post_version' => $post->fresh()->version(), 'comment' => 'Fix the price'])
        ->assertSuccessful();

    assertOnlySentTo(($this->everyone)(), [$this->editor], PostRejectedNotification::class);
    Notification::assertSentTo($this->editor, PostRejectedNotification::class, function ($n, $channels, $user) {
        return $n->toArray($user)['comment'] === 'Fix the price'
            && str_contains($n->toArray($user)['body'], 'Fix the price');
    });
});

it('tells the post author and earlier commenters about a comment, not the commenter', function () {
    $post = postOn([$this->facebook], PostStatus::Scheduled, now()->addDay(), ['author_id' => $this->editor->id]);
    commentOn($post, $this->editor2, 'First');
    Notification::fake();

    commentOn($post, $this->approver, 'Second')->assertSessionHasNoErrors();

    assertOnlySentTo(($this->everyone)(), [$this->editor, $this->editor2], PostCommentedNotification::class);
});

it('never tells clients about internal comments', function () {
    $post = postOn([$this->facebook], PostStatus::PendingApproval, now()->addDay(), ['author_id' => $this->editor->id]);
    commentOn($post, $this->client, 'Client question');
    Notification::fake();

    commentOn($post, $this->editor2, 'Team only', internal: true);
    Notification::assertNotSentTo($this->client, PostCommentedNotification::class);
    Notification::assertSentTo($this->editor, PostCommentedNotification::class);

    commentOn($post, $this->editor2, 'For everyone');
    Notification::assertSentTo($this->client, PostCommentedNotification::class);
});

it('never tells clients about comments on a draft', function () {
    $post = postOn([$this->facebook], PostStatus::PendingApproval, now()->addDay(), ['author_id' => $this->editor->id]);
    commentOn($post, $this->client, 'Client question');
    $post->forceFill(['status' => PostStatus::Draft])->save();
    Notification::fake();

    commentOn($post, $this->editor2, 'Back in draft');

    Notification::assertNotSentTo($this->client, PostCommentedNotification::class);
    Notification::assertSentTo($this->editor, PostCommentedNotification::class);
});

it('tells owners and admins to reconnect a channel', function () {
    ChannelNeedsReconnect::dispatch($this->facebook, 'Token expired');

    assertOnlySentTo(($this->everyone)(), [$this->owner, $this->admin], ChannelNeedsReconnectNotification::class);
    Notification::assertSentTo($this->owner, ChannelNeedsReconnectNotification::class, function ($n, $channels, $user) {
        $mail = $n->toMail($user);

        return $mail->actionText === 'Reconnect'
            && $mail->actionUrl === route('channels.index')
            && $n->toArray($user)['url'] === '/channels';
    });
});

it('tells the author, owners and admins when a publish ends unknown', function () {
    $post = publishingPost([$this->facebook], ['author_id' => $this->editor->id]);
    $target = $post->targets()->acrossWorkspaces()->sole();

    app(CurrentWorkspace::class)->runAs($this->workspace, fn () => PostTargetNeedsAttention::dispatch($target, 'Timed out'));

    assertOnlySentTo(($this->everyone)(), [$this->owner, $this->admin, $this->editor], PublishNeedsAttentionNotification::class);
    Notification::assertSentTo($this->editor, PublishNeedsAttentionNotification::class, fn ($n) => $n->outcome === 'unknown');
});

it('tells the author, owners and admins when publishing failed or partly failed', function (array $results, string $outcome) {
    $channels = [$this->facebook, channelIn($this->workspace, SocialProvider::LinkedIn)];
    $post = publishingPost($channels, ['author_id' => $this->editor->id]);

    foreach ($post->targets()->acrossWorkspaces()->orderBy('id')->get() as $i => $target) {
        $target->forceFill(['status' => $results[$i], 'error' => $results[$i] === PostTargetStatus::Failed ? 'Boom' : null])->save();
    }

    app(CurrentWorkspace::class)->runAs($this->workspace, fn () => freshPost($post)->refreshPublishStatus());

    assertOnlySentTo(($this->everyone)(), [$this->owner, $this->admin, $this->editor], PublishNeedsAttentionNotification::class);
    Notification::assertSentTo($this->editor, PublishNeedsAttentionNotification::class, fn ($n) => $n->outcome === $outcome);
})->with([
    'failed' => [[PostTargetStatus::Failed, PostTargetStatus::Failed], 'failed'],
    'partially published' => [[PostTargetStatus::Published, PostTargetStatus::Failed], 'partially_published'],
]);

it('fires PostPublishFailed once, on the transition', function () {
    Event::fake([PostPublishFailed::class]);
    $post = publishingPost([$this->facebook]);
    PostTarget::acrossWorkspaces()->where('post_id', $post->id)->update(['status' => PostTargetStatus::Failed]);

    freshPost($post)->refreshPublishStatus();
    freshPost($post)->refreshPublishStatus();

    Event::assertDispatchedTimes(PostPublishFailed::class, 1);
    expect(freshPost($post)->status)->toBe(PostStatus::Failed);
});

it('does not fire PostPublishFailed when everything published', function () {
    Event::fake([PostPublishFailed::class]);
    $post = publishingPost([$this->facebook]);
    PostTarget::acrossWorkspaces()->where('post_id', $post->id)->update(['status' => PostTargetStatus::Published]);

    freshPost($post)->refreshPublishStatus();

    Event::assertNotDispatched(PostPublishFailed::class);
});

it('sends each uploader one digest of their expiring files', function () {
    $outsider = User::factory()->create();
    $mine = collect([
        storedMedia($this->workspace, ['uploaded_by' => $this->editor->id, 'original_name' => 'a.jpg', 'expires_at' => now()->addDays(2)]),
        storedMedia($this->workspace, ['uploaded_by' => $this->editor->id, 'original_name' => 'b.jpg', 'expires_at' => now()->addDays(2)]),
        storedMedia($this->workspace, ['uploaded_by' => $this->editor->id, 'original_name' => 'c.jpg', 'expires_at' => now()->addDays(3)]),
    ]);
    $theirs = storedMedia($this->workspace, ['uploaded_by' => $this->owner->id, 'original_name' => 'd.jpg', 'expires_at' => now()->addDays(2)]);
    $gone = storedMedia($this->workspace, ['uploaded_by' => $outsider->id, 'original_name' => 'e.jpg', 'expires_at' => now()->addDays(2)]);

    MediaExpiringSoon::dispatch($this->workspace, $mine->push($theirs)->push($gone)->values());

    Notification::assertSentToTimes($this->editor, MediaExpiringDigestNotification::class, 1);
    Notification::assertSentTo($this->editor, MediaExpiringDigestNotification::class, fn ($n) => $n->files === ['a.jpg', 'b.jpg', 'c.jpg']);
    Notification::assertSentTo($this->owner, MediaExpiringDigestNotification::class, fn ($n) => $n->files === ['d.jpg']);
    Notification::assertNotSentTo($outsider, MediaExpiringDigestNotification::class);
    Notification::assertNotSentTo($this->admin, MediaExpiringDigestNotification::class);
});

it('sends the media digest from the daily cleanup command', function () {
    storedMedia($this->workspace, ['uploaded_by' => $this->editor->id, 'original_name' => 'a.jpg', 'expires_at' => now()->addDay()]);
    storedMedia($this->workspace, ['uploaded_by' => $this->editor->id, 'original_name' => 'b.jpg', 'expires_at' => now()->addDay()]);

    $this->artisan('media:cleanup-expired')->assertSuccessful();
    $this->artisan('media:cleanup-expired')->assertSuccessful();

    Notification::assertSentToTimes($this->editor, MediaExpiringDigestNotification::class, 1);
});

it('does not notify members who were removed before the event', function () {
    requireApproval($this->workspace);
    app(WorkspaceMembers::class)->remove($this->workspace, $this->approver);

    $this->actingAs($this->editor)->post(route('posts.store'), postPayload([$this->facebook]));

    Notification::assertNotSentTo($this->approver, PostSubmittedForApprovalNotification::class);
    Notification::assertSentTo($this->owner, PostSubmittedForApprovalNotification::class);
});

it('drops a queued notification for a member removed before it is sent', function () {
    $notification = new PostApprovedNotification($this->workspace->id, $this->workspace->name, 'Ana', 1, 'Hello');
    expect($notification->shouldSend($this->editor, 'mail'))->toBeTrue();

    app(WorkspaceMembers::class)->remove($this->workspace, $this->editor);

    expect($notification->shouldSend($this->editor->fresh(), 'mail'))->toBeFalse();
    Notification::send($this->editor, $notification);
    Notification::assertNotSentTo($this->editor, PostApprovedNotification::class);
});

it('drops an approval request for someone who is no longer an approver', function () {
    $notification = new PostSubmittedForApprovalNotification($this->workspace->id, $this->workspace->name, 'Ana', 1, 'Hello');
    $this->workspace->users()->updateExistingPivot($this->approver->id, ['role' => WorkspaceRole::Editor->value]);

    expect($notification->shouldSend($this->approver, 'database'))->toBeFalse();
});

it('skips the email but keeps the in-app notification when email is off', function () {
    NotificationPreferences::saveEmail($this->editor, [NotificationType::PostApproved->value => false]);
    requireApproval($this->workspace);
    $post = pendingPost([$this->facebook], $this->editor);

    $this->actingAs($this->approver)->postJson(route('posts.approve', $post), ['post_version' => $post->fresh()->version()])->assertSuccessful();

    Notification::assertSentTo($this->editor, PostApprovedNotification::class, fn ($n, $channels) => ! in_array('mail', $channels, true)
        && in_array(WorkspaceDatabaseChannel::class, $channels, true));
});

it('emails by default for approvals and failures, not for comments', function () {
    $user = $this->editor->fresh();

    expect(NotificationPreferences::wantsEmail($user, NotificationType::ApprovalRequested))->toBeTrue()
        ->and(NotificationPreferences::wantsEmail($user, NotificationType::PostRejected))->toBeTrue()
        ->and(NotificationPreferences::wantsEmail($user, NotificationType::PublishFailed))->toBeTrue()
        ->and(NotificationPreferences::wantsEmail($user, NotificationType::ChannelReconnect))->toBeTrue()
        ->and(NotificationPreferences::wantsEmail($user, NotificationType::PostCommented))->toBeFalse();
});

it('never mails a single comment notification (comments are mailed as a digest)', function () {
    NotificationPreferences::saveEmail($this->editor, [NotificationType::PostCommented->value => true]);
    $n = new PostCommentedNotification($this->workspace->id, $this->workspace->name, 'Ana', 1, 1, 'Post', 'Hi', false);

    expect($n->via($this->editor->fresh()))->not->toContain('mail');
});
