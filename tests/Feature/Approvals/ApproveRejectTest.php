<?php

use App\Enums\ApprovalAction;
use App\Enums\PostStatus;
use App\Enums\SocialProvider;
use App\Enums\WorkspaceRole;
use App\Events\PostApproved;
use App\Events\PostRejected;
use App\Jobs\PublishToChannel;
use App\Models\Approval;
use App\Models\Post;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Queue;
use Inertia\Testing\AssertableInertia as Assert;

beforeEach(function () {
    $this->travelTo(CarbonImmutable::parse('2027-03-01 08:00', 'UTC'));

    $this->owner = User::factory()->withWorkspace()->create();
    $this->workspace = $this->owner->currentWorkspace;
    $this->facebook = channelIn($this->workspace, SocialProvider::Facebook);
    $this->editor = memberOf($this->workspace, WorkspaceRole::Editor);
    $this->approver = memberOf($this->workspace, WorkspaceRole::Approver);
    requireApproval($this->workspace);
});

function approveAs(User $user, $post, array $data = [])
{
    return test()->actingAs($user)->postJson(route('posts.approve', $post), [
        'post_version' => freshPost($post)->version(),
        ...$data,
    ]);
}

function rejectAs(User $user, $post, array $data = [])
{
    return test()->actingAs($user)->postJson(route('posts.reject', $post), [
        'post_version' => freshPost($post)->version(),
        ...$data,
    ]);
}

function history($post): array
{
    return Approval::acrossWorkspaces()->where('post_id', $post->id)->orderBy('id')->get()
        ->map(fn (Approval $a) => [$a->action->value, $a->user_id, $a->comment])->all();
}

it('approves a pending post with a future time: scheduled, history row, event', function () {
    Event::fake([PostApproved::class]);
    $post = pendingPost([$this->facebook], $this->editor, '2027-03-02 10:00:00');

    approveAs($this->approver, $post)->assertOk()->assertJsonPath('status', 'scheduled');

    expect(freshPost($post)->status)->toBe(PostStatus::Scheduled)
        ->and(freshPost($post)->scheduled_at->format('Y-m-d H:i'))->toBe('2027-03-02 10:00')
        ->and(history($post))->toBe([
            ['submitted', $this->editor->id, null],
            ['approved', $this->approver->id, null],
        ]);
    Event::assertDispatched(PostApproved::class, fn ($e) => $e->post->is($post) && $e->approver->is($this->approver) && $e->approval->action === ApprovalAction::Approved);
});

it('refuses to approve when the scheduled time has passed', function () {
    $post = pendingPost([$this->facebook], $this->editor, now()->subMinute());

    approveAs($this->approver, $post)
        ->assertUnprocessable()
        ->assertJsonPath('errors.scheduled_at.0', 'The scheduled time has passed. Pick a new time or approve & publish now.');

    expect(freshPost($post)->status)->toBe(PostStatus::PendingApproval)
        ->and(history($post))->toHaveCount(1);
});

it('approves a past post with "approve & publish now": queued right away', function () {
    Queue::fake();
    $post = pendingPost([$this->facebook], $this->editor, now()->subHour());

    approveAs($this->approver, $post, ['publish_now' => true])->assertOk()->assertJsonPath('status', 'publishing');

    expect(freshPost($post)->status)->toBe(PostStatus::Publishing);
    Queue::assertPushed(PublishToChannel::class, 1);
});

it('approves a past post with a new time the approver picked', function () {
    $post = pendingPost([$this->facebook], $this->editor, now()->subHour());

    approveAs($this->approver, $post, ['scheduled_at' => '2027-03-03T09:00', 'timezone' => 'Asia/Dhaka'])->assertOk();

    $post = freshPost($post);
    expect($post->status)->toBe(PostStatus::Scheduled)
        ->and($post->scheduled_at->format('Y-m-d H:i'))->toBe('2027-03-03 03:00')
        ->and($post->timezone)->toBe('Asia/Dhaka');

    $other = pendingPost([$this->facebook], $this->editor, now()->subHour());
    approveAs($this->approver, $other, ['scheduled_at' => '2027-02-01T09:00', 'timezone' => 'UTC'])
        ->assertUnprocessable()->assertJsonValidationErrors('scheduled_at');
});

it('rejects without a comment with 422', function () {
    $post = pendingPost([$this->facebook], $this->editor);

    rejectAs($this->approver, $post)->assertUnprocessable()->assertJsonValidationErrors('comment');
    rejectAs($this->approver, $post, ['comment' => ''])->assertUnprocessable()->assertJsonValidationErrors('comment');

    expect(freshPost($post)->status)->toBe(PostStatus::PendingApproval);
});

it('rejects with a comment: back to draft, comment in history, event', function () {
    Event::fake([PostRejected::class]);
    $post = pendingPost([$this->facebook], $this->editor);

    rejectAs($this->approver, $post, ['comment' => 'Wrong price in the second line.'])->assertOk();

    expect(freshPost($post)->status)->toBe(PostStatus::Draft)
        ->and(history($post)[1])->toBe(['rejected', $this->approver->id, 'Wrong price in the second line.']);
    Event::assertDispatched(PostRejected::class, fn ($e) => $e->approval->comment === 'Wrong price in the second line.');
});

it('refuses a decision on a post that is no longer pending', function () {
    $post = pendingPost([$this->facebook], $this->editor);
    approveAs($this->approver, $post)->assertOk();

    approveAs($this->approver, $post)->assertStatus(409)->assertJsonPath('errors.post.0', 'This post is no longer waiting for approval.');
    rejectAs($this->approver, $post, ['comment' => 'Too late'])->assertStatus(409);
    expect(history($post))->toHaveCount(2);
});

it('answers 409 when the post changed since the approver opened it', function () {
    $post = pendingPost([$this->facebook], $this->editor, '2027-03-05 10:00:00');

    // The approver opens the Needs approval page and keeps that version.
    $version = null;
    $this->actingAs($this->approver)->get(route('approvals.index'))
        ->assertInertia(function (Assert $page) use (&$version) {
            $version = $page->toArray()['props']['posts'][0]['version'];

            return $page;
        });

    // Meanwhile the editor changes the text (same second: no travel needed).
    $this->actingAs($this->editor)
        ->put(route('posts.update', $post), postPayload([$this->facebook], ['content' => 'Changed while in review']))
        ->assertSessionHasNoErrors();

    $this->actingAs($this->approver)
        ->postJson(route('posts.approve', $post), ['post_version' => $version])
        ->assertStatus(409)
        ->assertJsonPath('message', 'This post changed since you opened it. Review the latest version.');
    expect(freshPost($post)->status)->toBe(PostStatus::PendingApproval);

    approveAs($this->approver, $post)->assertOk();
    expect(freshPost($post)->status)->toBe(PostStatus::Scheduled);
});

it('detects a target-only change (an override) as a new version', function () {
    $post = pendingPost([$this->facebook], $this->editor, '2027-03-05 10:00:00');
    $before = freshPost($post)->version();

    $this->actingAs($this->editor)->put(route('posts.update', $post), postPayload([$this->facebook], [
        'content' => freshPost($post)->content,
        'scheduled_at' => '2027-03-05T10:00',
        'overrides' => [$this->facebook->id => 'Facebook-only wording'],
    ]))->assertSessionHasNoErrors();

    expect(freshPost($post)->version())->not->toBe($before);
});

it('requires the post version', function () {
    $post = pendingPost([$this->facebook], $this->editor);

    $this->actingAs($this->approver)->postJson(route('posts.approve', $post))
        ->assertUnprocessable()->assertJsonValidationErrors('post_version');
    $this->actingAs($this->approver)->postJson(route('posts.reject', $post), ['comment' => 'No'])
        ->assertUnprocessable()->assertJsonValidationErrors('post_version');
});

it('does not let editors approve or reject', function () {
    $post = pendingPost([$this->facebook], $this->owner);

    approveAs($this->editor, $post)->assertForbidden();
    rejectAs($this->editor, $post, ['comment' => 'x'])->assertForbidden();
    $this->actingAs($this->editor)->get(route('approvals.index'))->assertForbidden();
});

it('lets owners, admins and approvers approve', function (string $role) {
    $reviewer = memberOf($this->workspace, WorkspaceRole::from($role));
    $post = pendingPost([$this->facebook], $this->editor);

    approveAs($reviewer, $post)->assertOk();
})->with(['owner', 'admin', 'approver']);

it('returns 404 for a post in another workspace', function () {
    $other = User::factory()->withWorkspace()->create();
    $foreign = pendingPost([channelIn($other->currentWorkspace)], $other);

    $this->actingAs($this->approver)->postJson(route('posts.approve', $foreign), ['post_version' => freshPost($foreign)->version()])->assertNotFound();
    $this->actingAs($this->approver)->postJson(route('posts.reject', $foreign), ['post_version' => 'x', 'comment' => 'x'])->assertNotFound();
    $this->actingAs($this->approver)->postJson(route('posts.comments.store', $foreign), ['body' => 'Hi'])->assertNotFound();
    $this->actingAs($this->approver)->get(route('posts.show', $foreign))->assertNotFound();

    expect(freshPost($foreign)->status)->toBe(PostStatus::PendingApproval);
});

/*
| Self-approval
*/

it('does not let the submitter approve or reject their own post', function () {
    requireApproval($this->workspace, adminsBypass: false);

    $this->actingAs($this->owner)->post(route('posts.store'), postPayload([$this->facebook]))->assertSessionHasNoErrors();
    $post = Post::acrossWorkspaces()->sole();
    expect($post->status)->toBe(PostStatus::PendingApproval);

    approveAs($this->owner, $post)->assertForbidden();
    rejectAs($this->owner, $post, ['comment' => 'Meh'])->assertForbidden();

    $this->actingAs($this->owner)->get(route('approvals.index'))
        ->assertInertia(fn (Assert $page) => $page
            ->where('posts.0.can_decide', false)
            ->where('posts.0.decide_blocked_reason', 'You submitted this post; another approver must review it.'));

    // Someone else may.
    approveAs($this->approver, $post)->assertOk();
});

it('lets the submitter approve when self-approval is allowed', function () {
    requireApproval($this->workspace, adminsBypass: false, allowSelfApproval: true);
    $post = pendingPost([$this->facebook], $this->owner);

    approveAs($this->owner, $post)->assertOk();
    expect(freshPost($post)->status)->toBe(PostStatus::Scheduled);
});

it('judges self-approval by the last submission, not the author', function () {
    // Written by the owner, last re-submitted by the editor: the owner may approve.
    $post = pendingPost([$this->facebook], $this->owner);
    $approval = new Approval(['post_id' => $post->id, 'user_id' => $this->editor->id, 'action' => ApprovalAction::Submitted]);
    $approval->workspace_id = $post->workspace_id;
    $approval->save();

    approveAs($this->owner, $post)->assertOk();
});

/*
| Needs approval page and badge
*/

it('lists only pending posts on the Needs approval page with a sidebar count', function () {
    $pending = pendingPost([$this->facebook], $this->editor);
    postOn([$this->facebook], PostStatus::Scheduled, now()->addDay());
    postOn([$this->facebook], PostStatus::Draft, null);

    $this->actingAs($this->approver)->get(route('approvals.index'))
        ->assertInertia(fn (Assert $page) => $page
            ->component('approvals/index')
            ->has('posts', 1)
            ->where('posts.0.id', $pending->id)
            ->where('posts.0.can_decide', true)
            ->where('posts.0.targets.0.channel.id', $this->facebook->id)
            ->where('pendingApprovals', 1));

    $this->actingAs($this->editor)->get(route('dashboard'))
        ->assertInertia(fn (Assert $page) => $page->where('pendingApprovals', null));
});
