<?php

use App\Enums\NotificationType;
use App\Enums\PostStatus;
use App\Enums\SocialProvider;
use App\Enums\WorkspaceRole;
use App\Jobs\SendCommentDigest;
use App\Models\User;
use App\Notifications\PostCommentedNotification;
use App\Notifications\PostCommentsDigestNotification;
use App\Support\NotificationPreferences;
use Illuminate\Support\Facades\Bus;
use Illuminate\Support\Facades\Notification;

beforeEach(function () {
    $this->owner = User::factory()->withWorkspace()->create();
    $this->workspace = $this->owner->currentWorkspace;
    $this->facebook = channelIn($this->workspace, SocialProvider::Facebook);
    $this->editor = memberOf($this->workspace, WorkspaceRole::Editor);
    $this->approver = memberOf($this->workspace, WorkspaceRole::Approver);
    $this->post = postOn([$this->facebook], PostStatus::PendingApproval, now()->addDay(), ['author_id' => $this->editor->id]);

    NotificationPreferences::saveEmail($this->editor, [NotificationType::PostCommented->value => true]);
    Notification::fake();
    Bus::fake([SendCommentDigest::class]);
});

function comment(User $user, $post, string $body, bool $internal = false): void
{
    test()->actingAs($user)
        ->post(route('posts.comments.store', $post), ['body' => $body, 'internal' => $internal])
        ->assertSessionHasNoErrors();
}

function runDigest(): void
{
    $jobs = Bus::dispatched(SendCommentDigest::class);
    expect($jobs)->toHaveCount(1);
    app()->call([$jobs->first(), 'handle']);
}

it('groups many comments on a post within the window into one email', function () {
    comment($this->approver, $this->post, 'One');
    comment($this->approver, $this->post, 'Two');
    comment($this->owner, $this->post, 'Three');

    // In-app: one per comment. Email: one job for the window, delayed by it.
    Notification::assertSentToTimes($this->editor, PostCommentedNotification::class, 3);
    Bus::assertDispatchedTimes(SendCommentDigest::class, 1);
    Bus::assertDispatched(SendCommentDigest::class, fn ($job) => $job->userId === $this->editor->id
        && $job->delay->greaterThan(now()->addMinutes(9)));

    runDigest();

    Notification::assertSentToTimes($this->editor, PostCommentsDigestNotification::class, 1);
    Notification::assertSentTo($this->editor, PostCommentsDigestNotification::class, function ($n, $channels, $user) {
        $html = (string) $n->toMail($user)->render();

        return $channels === ['mail']
            && array_column($n->comments, 'body') === ['One', 'Two', 'Three']
            && $n->title() === '3 new comments on a post'
            && str_contains($html, 'Three');
    });
});

it('starts a new window after the digest went out, without repeating comments', function () {
    comment($this->approver, $this->post, 'One');
    runDigest();

    $this->travel(11)->minutes();
    Bus::fake([SendCommentDigest::class]);
    Notification::fake();

    comment($this->approver, $this->post, 'Two');
    runDigest();

    Notification::assertSentTo($this->editor, PostCommentsDigestNotification::class,
        fn ($n) => array_column($n->comments, 'body') === ['Two']);
});

it('sends no comment email when the preference is off (the default)', function () {
    NotificationPreferences::saveEmail($this->editor, []);

    comment($this->approver, $this->post, 'One');

    Notification::assertSentTo($this->editor, PostCommentedNotification::class);
    Bus::assertNotDispatched(SendCommentDigest::class);
});

it('leaves internal comments out of a client digest', function () {
    $client = memberOf($this->workspace, WorkspaceRole::Client);
    comment($client, $this->post, 'Client asks');
    NotificationPreferences::saveEmail($client, [NotificationType::PostCommented->value => true]);
    Bus::fake([SendCommentDigest::class]);

    comment($this->approver, $this->post, 'Public answer');
    comment($this->approver, $this->post, 'Team note', internal: true);

    $job = Bus::dispatched(SendCommentDigest::class)->first(fn ($j) => $j->userId === $client->id);
    app()->call([$job, 'handle']);

    Notification::assertSentTo($client, PostCommentsDigestNotification::class,
        fn ($n) => array_column($n->comments, 'body') === ['Public answer']);
});

it('sends nothing if the recipient left the workspace before the window ended', function () {
    comment($this->approver, $this->post, 'One');
    $this->workspace->users()->detach($this->editor->id);

    runDigest();

    Notification::assertNotSentTo($this->editor, PostCommentsDigestNotification::class);
});
