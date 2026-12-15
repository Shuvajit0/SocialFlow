<?php

use App\Enums\ApprovalAction;
use App\Enums\PostStatus;
use App\Enums\SocialProvider;
use App\Enums\WorkspaceRole;
use App\Events\PostSubmittedForApproval;
use App\Jobs\PublishToChannel;
use App\Models\Approval;
use App\Models\Post;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Queue;
use Inertia\Testing\AssertableInertia as Assert;

beforeEach(function () {
    $this->travelTo(CarbonImmutable::parse('2027-03-01 08:00', 'UTC'));

    $this->owner = User::factory()->withWorkspace()->create();
    $this->workspace = $this->owner->currentWorkspace;
    $this->facebook = channelIn($this->workspace, SocialProvider::Facebook);
    $this->linkedin = channelIn($this->workspace, SocialProvider::LinkedIn);
    $this->editor = memberOf($this->workspace, WorkspaceRole::Editor);
    $this->admin = memberOf($this->workspace, WorkspaceRole::Admin);
});

function submittedRows(): array
{
    return Approval::acrossWorkspaces()->where('action', ApprovalAction::Submitted)->pluck('user_id', 'post_id')->all();
}

it('schedules straight away when approval is off', function () {
    Event::fake([PostSubmittedForApproval::class]);

    $this->actingAs($this->editor)->post(route('posts.store'), postPayload([$this->facebook]))->assertSessionHasNoErrors();

    expect(Post::acrossWorkspaces()->sole()->status)->toBe(PostStatus::Scheduled)
        ->and(submittedRows())->toBe([]);
    Event::assertNotDispatched(PostSubmittedForApproval::class);
});

it('sends an editor\'s schedule, publish now and queue to pending approval', function (string $action) {
    Event::fake([PostSubmittedForApproval::class]);
    Queue::fake();
    requireApproval($this->workspace);
    slotFor($this->facebook, 1, '10:00'); // Monday; 2027-03-01 is a Monday.

    $this->actingAs($this->editor)
        ->post(route('posts.store'), postPayload([$this->facebook], ['action' => $action]))
        ->assertSessionHasNoErrors()
        ->assertRedirect(route('posts.index', ['tab' => 'pending_approval']));

    $post = Post::acrossWorkspaces()->sole();
    expect($post->status)->toBe(PostStatus::PendingApproval)
        ->and(submittedRows())->toBe([$post->id => $this->editor->id]);

    Event::assertDispatched(PostSubmittedForApproval::class, fn ($e) => $e->post->is($post) && $e->submittedBy->is($this->editor));
    // "Publish now" waits for the approver: nothing is queued yet.
    Queue::assertNotPushed(PublishToChannel::class);
})->with(['schedule', 'publish_now', 'queue']);

it('keeps drafts as drafts when approval is on', function () {
    requireApproval($this->workspace);

    $this->actingAs($this->editor)->post(route('posts.store'), postPayload([$this->facebook], ['action' => 'draft']));

    expect(Post::acrossWorkspaces()->sole()->status)->toBe(PostStatus::Draft)
        ->and(submittedRows())->toBe([]);
});

it('lets owners and admins bypass approval when the option is on', function (string $who) {
    requireApproval($this->workspace, adminsBypass: true);

    $this->actingAs($this->{$who})->post(route('posts.store'), postPayload([$this->facebook]))->assertSessionHasNoErrors();

    expect(Post::acrossWorkspaces()->sole()->status)->toBe(PostStatus::Scheduled);
})->with(['owner', 'admin']);

it('sends owners and admins through approval when bypass is off', function (string $who) {
    requireApproval($this->workspace, adminsBypass: false);

    $this->actingAs($this->{$who})->post(route('posts.store'), postPayload([$this->facebook]))->assertSessionHasNoErrors();

    expect(Post::acrossWorkspaces()->sole()->status)->toBe(PostStatus::PendingApproval);
})->with(['owner', 'admin']);

it('only requires approval on the listed channels', function () {
    requireApproval($this->workspace, channels: [$this->linkedin]);

    $this->actingAs($this->editor)->post(route('posts.store'), postPayload([$this->facebook], ['content' => 'Facebook only']));
    $this->actingAs($this->editor)->post(route('posts.store'), postPayload([$this->facebook, $this->linkedin], ['content' => 'Both']));

    $statuses = Post::acrossWorkspaces()->pluck('status', 'content');
    expect($statuses['Facebook only'])->toBe(PostStatus::Scheduled)
        ->and($statuses['Both'])->toBe(PostStatus::PendingApproval);
});

it('sends an approved (scheduled) post back to approval when an editor edits it', function () {
    requireApproval($this->workspace);
    $post = postOn([$this->facebook], PostStatus::Scheduled, now()->addDays(2), ['author_id' => $this->editor->id]);

    $this->actingAs($this->editor)
        ->put(route('posts.update', $post), postPayload([$this->facebook], ['content' => 'Edited after approval']))
        ->assertSessionHasNoErrors();

    expect(freshPost($post)->status)->toBe(PostStatus::PendingApproval)
        ->and(submittedRows())->toBe([$post->id => $this->editor->id]);
});

it('sends a post back to approval when an editor drags it on the calendar', function () {
    requireApproval($this->workspace);
    // Written by the owner (who bypasses), moved by the editor: the mover counts.
    $post = postOn([$this->facebook], PostStatus::Scheduled, now()->addDays(2), ['author_id' => $this->owner->id]);

    $this->actingAs($this->editor)
        ->patch(route('posts.reschedule', $post), ['scheduled_at' => '2027-03-05T10:00', 'timezone' => 'UTC'])
        ->assertSessionHasNoErrors();

    expect(freshPost($post)->status)->toBe(PostStatus::PendingApproval);
});

it('never lets the scheduler pick up a pending post, even when it is overdue', function () {
    Queue::fake();
    $pending = pendingPost([$this->facebook], $this->editor, now()->subMinutes(5));
    $due = postOn([$this->facebook], PostStatus::Scheduled, now()->subMinute());

    Artisan::call('posts:dispatch-due');

    expect(freshPost($pending)->status)->toBe(PostStatus::PendingApproval)
        ->and(freshPost($due)->status)->toBe(PostStatus::Publishing);
    Queue::assertPushed(PublishToChannel::class, 1);
});

it('lists pending posts under their own tab, not under scheduled', function () {
    $pending = pendingPost([$this->facebook], $this->editor);
    $scheduled = postOn([$this->facebook], PostStatus::Scheduled, now()->addDay());

    $this->actingAs($this->owner)->get(route('posts.index', ['tab' => 'pending_approval']))
        ->assertInertia(fn (Assert $page) => $page->where('posts.data', fn ($posts) => collect($posts)->pluck('id')->all() === [$pending->id]));
    $this->actingAs($this->owner)->get(route('posts.index', ['tab' => 'scheduled']))
        ->assertInertia(fn (Assert $page) => $page->where('posts.data', fn ($posts) => collect($posts)->pluck('id')->all() === [$scheduled->id]));
});

it('shows the composer which channels need approval for this user', function () {
    requireApproval($this->workspace, channels: [$this->linkedin]);
    $post = postOn([$this->facebook], PostStatus::Draft, null);

    $this->actingAs($this->editor)->get(route('posts.edit', $post))
        ->assertInertia(fn (Assert $page) => $page
            ->where('approval.applies', true)
            ->where('approval.channel_ids', [$this->linkedin->id]));
    $this->actingAs($this->owner)->get(route('posts.edit', $post))
        ->assertInertia(fn (Assert $page) => $page->where('approval.applies', false));
});
