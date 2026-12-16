<?php

use App\Enums\AgentRunStatus;
use App\Enums\PostSource;
use App\Enums\PostStatus;
use App\Enums\SocialProvider;
use App\Enums\WorkspaceRole;
use App\Jobs\PublishToChannel;
use App\Jobs\RunAgent;
use App\Models\AgentRun;
use App\Models\AgentStep;
use App\Models\AiCreditLedgerEntry;
use App\Models\Approval;
use App\Notifications\AgentDraftsReadyNotification;
use App\Services\Agent\AgentRunner;
use App\Services\Agent\Drivers\FakeAgentDriver;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Queue;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\Support\ScriptedAgentDriver;

beforeEach(function () {
    [$this->workspace, $this->owner] = teamWorkspace('pro');
    $this->facebook = channelIn($this->workspace, SocialProvider::Facebook);
    $this->linkedin = channelIn($this->workspace, SocialProvider::LinkedIn);
});

afterEach(fn () => useAgentDriver(null));

it('runs on the queue, never in the request', function () {
    Queue::fake();

    $this->actingAs($this->owner)->post('/agent/runs', ['goal' => 'Winter menu', 'requested_posts' => 3])
        ->assertRedirect();

    $run = AgentRun::acrossWorkspaces()->sole();
    expect($run->status)->toBe(AgentRunStatus::Queued)
        ->and($run->steps_count)->toBe(0)
        ->and(agentPosts($this->workspace))->toHaveCount(0);

    Queue::assertPushedOn('agent', RunAgent::class, fn (RunAgent $job) => $job->runId === $run->id);
});

it('drafts the requested posts with the fake driver, all waiting for approval', function () {
    Notification::fake();

    $run = startAgentRun($this->owner, 3);

    expect($run->status)->toBe(AgentRunStatus::Completed)
        ->and($run->stop_reason)->toBeNull()
        ->and($run->requested_posts)->toBe(3);

    $posts = agentPosts($this->workspace);
    expect($posts)->toHaveCount(3)
        ->and($posts->every(fn ($p) => $p->status === PostStatus::PendingApproval && $p->source === PostSource::Agent && $p->agent_run_id === $run->id))->toBeTrue()
        ->and($posts->every(fn ($p) => $p->scheduled_at !== null && $p->scheduled_at->isFuture()))->toBeTrue();

    // The Agent is the submitter, not a person.
    expect(Approval::acrossWorkspaces()->whereIn('post_id', $posts->modelKeys())->pluck('user_id')->unique()->all())->toBe([null]);

    $tools = AgentStep::acrossWorkspaces()->where('agent_run_id', $run->id)->orderBy('sequence')->pluck('tool')->all();
    expect($tools)->toBe([
        'get_brand_profile', 'get_analytics', 'list_scheduled_posts', 'get_best_times',
        'generate_caption', 'create_draft_post',
        'generate_caption', 'create_draft_post',
        'generate_caption', 'create_draft_post',
        'request_approval',
    ]);

    Notification::assertSentTo($this->owner, AgentDraftsReadyNotification::class, fn ($n) => $n->count === 3 && $n->runId === $run->id);
});

it('drafts the number from the field whatever language the goal is in', function (string $goal) {
    $run = startAgentRun($this->owner, 5, $goal);

    expect($run->status)->toBe(AgentRunStatus::Completed)
        ->and($run->stop_reason)->toBeNull()
        ->and(agentPosts($this->workspace))->toHaveCount(5);
})->with([
    'Spanish' => 'Tres publicaciones sobre el menú de invierno',
    'Bangla' => 'শীতের মেনু নিয়ে পোস্ট',
]);

it('validates the number of posts against the daily cap', function () {
    $this->actingAs($this->owner)->post('/agent/runs', ['goal' => 'Winter', 'requested_posts' => 11])
        ->assertSessionHasErrors('requested_posts');

    $this->workspace->forceFill(['agent_daily_cap' => 4])->save();

    $this->actingAs($this->owner)->post('/agent/runs', ['goal' => 'Winter', 'requested_posts' => 5])
        ->assertSessionHasErrors('requested_posts');

    $this->actingAs($this->owner)->post('/agent/runs', ['goal' => 'Winter', 'requested_posts' => 0])
        ->assertSessionHasErrors('requested_posts');

    expect(AgentRun::acrossWorkspaces()->count())->toBe(0)
        ->and(AiCreditLedgerEntry::acrossWorkspaces()->count())->toBe(0);
});

it('never schedules or publishes, even with approval turned off and the owner starting it', function () {
    Queue::fake([PublishToChannel::class]);
    useAgentDriver(new ScriptedAgentDriver([
        ...ScriptedAgentDriver::drafts(ScriptedAgentDriver::distinctTexts(2), [$this->facebook->id, $this->linkedin->id]),
        // Tool names a model might make up.
        ['publish_post', ['post_id' => 1]],
        ['schedule_post', ['post_id' => 1]],
    ]));

    $run = startAgentRun($this->owner, 2);

    expect(agentPosts($this->workspace)->pluck('status')->unique()->all())->toBe([PostStatus::PendingApproval]);
    expect(AgentStep::acrossWorkspaces()->where('agent_run_id', $run->id)->whereIn('tool', ['publish_post', 'schedule_post'])->pluck('status')->unique()->all())
        ->toBe([AgentStep::STATUS_REFUSED]);

    $this->artisan('posts:dispatch-due')->assertSuccessful();
    Queue::assertNotPushed(PublishToChannel::class);

    expect(AgentRunner::TOOLS)->toHaveCount(7);
    $names = app(AgentRunner::class)->toolBox($run)->names();
    expect($names)->toBe(['get_brand_profile', 'get_analytics', 'get_best_times', 'list_scheduled_posts', 'generate_caption', 'create_draft_post', 'request_approval']);
});

it('lets the person who started the run approve its drafts', function () {
    requireApproval($this->workspace, adminsBypass: false);
    $run = startAgentRun($this->owner, 1);
    $post = agentPosts($this->workspace)->first();

    $this->actingAs($this->owner)->post("/posts/{$post->id}/approve", ['post_version' => $post->version()])
        ->assertSessionHasNoErrors();

    expect(freshPost($post)->status)->toBe(PostStatus::Scheduled);
});

it('ends the run at the step limit', function () {
    config(['agent.max_steps' => 4]);
    useAgentDriver(new ScriptedAgentDriver(array_fill(0, 8, ['get_analytics', ['days' => 30]]), ignoreStop: true));

    $run = startAgentRun($this->owner, 1)->refresh();

    expect($run->status)->toBe(AgentRunStatus::Completed)
        ->and($run->stop_reason)->toBe(AgentRun::STOP_MAX_STEPS)
        ->and(AgentStep::acrossWorkspaces()->where('agent_run_id', $run->id)->count())->toBe(4);
});

it('shows the agent page to owners, admins and editors only', function (WorkspaceRole $role, int $status) {
    $user = memberOf($this->workspace, $role);

    $this->actingAs($user)->get('/agent')->assertStatus($status);
    $this->actingAs($user)->post('/agent/runs', ['goal' => 'x', 'requested_posts' => 1])->assertStatus($status === 200 ? 302 : 403);
})->with([
    'admin' => [WorkspaceRole::Admin, 200],
    'editor' => [WorkspaceRole::Editor, 200],
    'approver' => [WorkspaceRole::Approver, 403],
    'client' => [WorkspaceRole::Client, 403],
]);

it('shows the run with its step log and draft links, and the polling status', function () {
    $run = startAgentRun($this->owner, 2);
    $post = agentPosts($this->workspace)->first();

    $this->actingAs($this->owner)->get("/agent/runs/{$run->id}")
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->component('agent/show')
            ->where('run.status', 'completed')
            ->where('run.drafts_count', 2)
            ->where('run.drafts.0.url', "/posts/{$post->id}")
            ->where('run.steps.0.tool', 'get_brand_profile')
            ->where('run.steps.0.label', 'Read the brand profile'));

    $this->actingAs($this->owner)->getJson("/agent/runs/{$run->id}/status")
        ->assertOk()
        ->assertJsonPath('status', 'completed')
        ->assertJsonPath('active', false)
        ->assertJsonCount(2, 'drafts');
});

it('hides other workspaces\' runs', function () {
    [$other, $otherOwner] = teamWorkspace('pro');
    channelIn($other, SocialProvider::Facebook);
    $run = startAgentRun($otherOwner, 1);

    $this->actingAs($this->owner)->get("/agent/runs/{$run->id}")->assertNotFound();
    $this->actingAs($this->owner)->getJson("/agent/runs/{$run->id}/status")->assertNotFound();
});

it('keeps fake driver usage in the run totals', function () {
    $run = startAgentRun($this->owner, 1);

    expect($run->input_tokens)->toBeGreaterThanOrEqual(FakeAgentDriver::STEP_INPUT_TOKENS * 7)
        ->and($run->credits_used)->toBeGreaterThan(0);
});
