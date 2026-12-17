<?php

use App\Enums\ApprovalAction;
use App\Enums\PostStatus;
use App\Enums\SocialProvider;
use App\Enums\WorkspaceRole;
use App\Http\Presenters\PostPresenter;
use App\Models\Approval;
use App\Models\PostComment;
use App\Models\User;
use App\Support\CurrentWorkspace;
use Carbon\CarbonImmutable;
use Inertia\Testing\AssertableInertia as Assert;

beforeEach(function () {
    $this->travelTo(CarbonImmutable::parse('2027-03-01 08:00', 'UTC'));

    $this->owner = User::factory()->withWorkspace()->create();
    $this->workspace = $this->owner->currentWorkspace;
    $this->facebook = channelIn($this->workspace, SocialProvider::Facebook);
    $this->editor = memberOf($this->workspace, WorkspaceRole::Editor);
    $this->client = memberOf($this->workspace, WorkspaceRole::Client);
    requireApproval($this->workspace);
});

it('forbids clients from editing, creating and moving posts', function () {
    $post = postOn([$this->facebook], PostStatus::Scheduled, now()->addDay());

    $this->actingAs($this->client)->get(route('posts.create'))->assertForbidden();
    $this->actingAs($this->client)->get(route('posts.edit', $post))->assertForbidden();
    $this->actingAs($this->client)->post(route('posts.store'), postPayload([$this->facebook]))->assertForbidden();
    $this->actingAs($this->client)->put(route('posts.update', $post), postPayload([$this->facebook]))->assertForbidden();
    $this->actingAs($this->client)->patch(route('posts.reschedule', $post), ['scheduled_at' => '2027-03-05T10:00', 'timezone' => 'UTC'])->assertForbidden();
});

it('closes channels, media, team and settings pages to clients', function (string $uri) {
    $this->actingAs($this->client)->get($uri)->assertForbidden();
})->with(['/channels', '/media', '/members', '/workspace/settings']);

it('keeps those pages open to editors (except settings)', function () {
    foreach (['/channels', '/media', '/members'] as $uri) {
        $this->actingAs($this->editor)->get($uri)->assertOk();
    }
    $this->actingAs($this->editor)->get('/workspace/settings')->assertForbidden();
});

it('lets clients approve, reject and comment', function () {
    $a = pendingPost([$this->facebook], $this->editor);
    $b = pendingPost([$this->facebook], $this->editor);

    $this->actingAs($this->client)->postJson(route('posts.approve', $a), ['post_version' => freshPost($a)->version()])->assertOk();
    $this->actingAs($this->client)->postJson(route('posts.reject', $b), ['post_version' => freshPost($b)->version(), 'comment' => 'Not on brand'])->assertOk();
    $this->actingAs($this->client)->post(route('posts.comments.store', $a), ['body' => 'Looks great'])->assertRedirect();

    expect(freshPost($a)->status)->toBe(PostStatus::Scheduled)
        ->and(freshPost($b)->status)->toBe(PostStatus::Draft);
    $this->actingAs($this->client)->get(route('approvals.index'))->assertOk();
});

it('lets an approver approve but not open the composer', function () {
    $approver = memberOf($this->workspace, WorkspaceRole::Approver);
    $post = pendingPost([$this->facebook], $this->editor);

    $this->actingAs($approver)->get(route('posts.edit', $post))->assertForbidden();
    $this->actingAs($approver)->get(route('posts.show', $post))->assertOk();
    $this->actingAs($approver)->postJson(route('posts.approve', $post), ['post_version' => freshPost($post)->version()])->assertOk();
});

it('hides drafts from clients in the list, counts, calendar and post page', function () {
    $draft = postOn([$this->facebook], PostStatus::Draft, now()->addDay());
    $pending = pendingPost([$this->facebook], $this->editor, now()->addDays(2));

    $this->actingAs($this->client)->get(route('posts.index'))
        ->assertInertia(fn (Assert $page) => $page
            ->where('posts.data', fn ($posts) => collect($posts)->pluck('id')->all() === [$pending->id])
            ->where('tabs', fn ($tabs) => ! collect($tabs)->pluck('key')->contains('draft')
                && collect($tabs)->firstWhere('key', 'all')['count'] === 1));

    $this->actingAs($this->client)->get(route('posts.index', ['tab' => 'draft']))
        ->assertInertia(fn (Assert $page) => $page->where('tab', 'all'));

    $this->actingAs($this->client)->get(route('calendar', ['date' => '2027-03-01']))
        ->assertInertia(fn (Assert $page) => $page
            ->where('posts', fn ($posts) => collect($posts)->pluck('id')->all() === [$pending->id])
            ->where('canEdit', false));

    $this->actingAs($this->client)->get(route('posts.show', $draft))->assertNotFound();
    $this->actingAs($this->client)->post(route('posts.comments.store', $draft), ['body' => 'Hi'])->assertNotFound();
    $this->actingAs($this->client)->get(route('posts.show', $pending))->assertOk();

    // Team members still see drafts.
    $this->actingAs($this->editor)->get(route('posts.show', $draft))->assertOk();
});

it('hides internal comments from clients but shows them the approval history', function () {
    $post = pendingPost([$this->facebook], $this->editor);
    $this->actingAs($this->editor)->post(route('posts.comments.store', $post), ['body' => 'Client is picky about emojis', 'internal' => true]);
    $this->actingAs($this->editor)->post(route('posts.comments.store', $post), ['body' => 'Ready for review']);
    $this->actingAs($this->client)->postJson(route('posts.reject', $post), ['post_version' => freshPost($post)->version(), 'comment' => 'Fix the price']);

    // The rejected post is a draft now: re-submit so the client can open it.
    $this->actingAs($this->editor)->put(route('posts.update', $post), postPayload([$this->facebook]))->assertSessionHasNoErrors();

    $clientThread = null;
    $this->actingAs($this->client)->get(route('posts.show', $post))
        ->assertInertia(function (Assert $page) use (&$clientThread) {
            $clientThread = $page->toArray()['props']['thread'];

            return $page->where('canMarkInternal', false);
        });

    expect(collect($clientThread)->where('type', 'comment')->pluck('body')->all())->toBe(['Ready for review'])
        ->and(collect($clientThread)->where('type', 'approval')->map(fn ($e) => [$e['action'], $e['body']])->values()->all())->toBe([
            ['submitted', null],
            ['rejected', 'Fix the price'],
            ['submitted', null],
        ]);

    $this->actingAs($this->editor)->get(route('posts.show', $post))
        ->assertInertia(fn (Assert $page) => $page
            ->where('canMarkInternal', true)
            ->where('thread', fn ($thread) => collect($thread)->where('type', 'comment')->pluck('body')->all()
                === ['Client is picky about emojis', 'Ready for review']));
});

it('stores a client\'s comment as not internal even if they ask', function () {
    $post = pendingPost([$this->facebook], $this->editor);

    $this->actingAs($this->client)->post(route('posts.comments.store', $post), ['body' => 'Sneaky', 'internal' => true]);

    expect(PostComment::acrossWorkspaces()->sole()->internal)->toBeFalse();
});

it('hides channels, media and team from the client sidebar data', function () {
    $this->actingAs($this->client)->get(route('dashboard'))
        ->assertInertia(fn (Assert $page) => $page
            ->where('currentWorkspace.role', 'client')
            ->where('currentWorkspace.can.viewWorkspaceTools', false)
            ->where('currentWorkspace.can.approvePosts', true)
            ->where('currentWorkspace.can.editContent', false));
});

it('orders same-second thread entries by numeric id, approvals before comments', function () {
    $post = postOn([$this->facebook], PostStatus::Draft, now()->addDay());

    // Ids that cross a digit boundary: as strings 'a100000' sorts before 'a99999'.
    foreach ([100000 => ApprovalAction::Rejected, 99999 => ApprovalAction::Submitted] as $id => $action) {
        $approval = new Approval(['post_id' => $post->id, 'user_id' => $this->editor->id, 'action' => $action]);
        $approval->id = $id;
        $approval->workspace_id = $this->workspace->id;
        $approval->save();
    }
    (new PostComment(['post_id' => $post->id, 'user_id' => $this->editor->id, 'body' => 'Same second']))
        ->forceFill(['workspace_id' => $this->workspace->id])->save();

    $thread = app(CurrentWorkspace::class)->runAs($this->workspace, fn () => app(PostPresenter::class)->thread($post, WorkspaceRole::Editor));

    expect(collect($thread)->map(fn ($e) => $e['action'] ?? $e['body'])->all())
        ->toBe(['submitted', 'rejected', 'Same second'])
        ->and($thread[0])->not->toHaveKeys(['sort', 'rank', 'id']);
});
