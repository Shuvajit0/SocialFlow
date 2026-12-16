<?php

use App\Enums\AgentRunStatus;
use App\Enums\SocialProvider;
use App\Models\AgentRun;
use App\Models\AiCreditLedgerEntry;
use App\Services\Ai\AiCredits;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Queue;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\Support\ScriptedAgentDriver;

beforeEach(function () {
    [$this->workspace, $this->owner] = teamWorkspace('pro');
    $this->facebook = channelIn($this->workspace, SocialProvider::Facebook);
    $this->linkedin = channelIn($this->workspace, SocialProvider::LinkedIn);
});

afterEach(fn () => useAgentDriver(null));

/*
| Plan gating
*/

it('is not on the free plan: upgrade message and 403', function () {
    $this->workspace->forceFill(['plan' => 'free'])->save();

    $this->actingAs($this->owner)->get('/agent')
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->component('agent/index')
            ->where('agent.enabled', false)
            ->where('agent.upgrade_message', fn ($m) => str_contains($m, 'Upgrade')));

    $this->actingAs($this->owner)->post('/agent/runs', ['goal' => 'Winter', 'requested_posts' => 1])->assertForbidden();
    expect(AgentRun::acrossWorkspaces()->count())->toBe(0);
});

it('reserves the plan\'s token budget up front', function (string $plan, int $budget) {
    Queue::fake();
    $this->workspace->forceFill(['plan' => $plan])->save();

    $this->actingAs($this->owner)->post('/agent/runs', ['goal' => 'Winter', 'requested_posts' => 1])->assertRedirect();

    $run = AgentRun::acrossWorkspaces()->sole();
    $entry = AiCreditLedgerEntry::acrossWorkspaces()->sole();

    expect($run->token_budget)->toBe($budget)
        ->and($entry->agent_run_id)->toBe($run->id)
        ->and($entry->status)->toBe(AiCreditLedgerEntry::STATUS_RESERVED)
        ->and($entry->reserved_credits)->toBe(app(AiCredits::class)->creditsFor($budget))
        ->and($run->reserved_credits)->toBe($entry->reserved_credits)
        ->and(aiBalance($this->workspace)->text_credits_reserved)->toBe($entry->reserved_credits);
})->with([
    'starter' => ['starter', 20000],
    'pro' => ['pro', 40000],
    'agency' => ['agency', 80000],
]);

it('takes budgets from config', function () {
    config(['plans.plans.pro.agent.token_budget' => 5000, 'plans.plans.free.agent.enabled' => true, 'plans.plans.free.agent.token_budget' => 4000]);
    useAgentDriver(new ScriptedAgentDriver(array_fill(0, 40, ['get_analytics', ['days' => 7]]), inputTokens: 400, outputTokens: 100));

    $run = startAgentRun($this->owner, 1);

    expect($run->token_budget)->toBe(5000)
        ->and($run->stop_reason)->toBe(AgentRun::STOP_TOKEN_BUDGET)
        ->and($run->status)->toBe(AgentRunStatus::Completed)
        ->and($run->totalTokens())->toBeLessThanOrEqual(5000 + 500);

    $this->workspace->forceFill(['plan' => 'free'])->save();
    $this->actingAs($this->owner)->get('/agent')->assertInertia(fn (Assert $page) => $page->where('agent.enabled', true));
});

/*
| Credits
*/

it('refuses to start without enough credits and creates nothing', function () {
    leaveAiCredits($this->workspace, 2);

    $this->actingAs($this->owner)->post('/agent/runs', ['goal' => 'Winter', 'requested_posts' => 1])
        ->assertSessionHasErrors('goal');

    expect(AgentRun::acrossWorkspaces()->count())->toBe(0)
        ->and(AiCreditLedgerEntry::acrossWorkspaces()->count())->toBe(0);
});

it('stops when the credits run out mid-run, charges what was used and returns the rest', function () {
    // 6 credits left: the run reserves those (less than the 40 of the budget).
    leaveAiCredits($this->workspace, 6);
    useAgentDriver(new ScriptedAgentDriver(array_fill(0, 30, ['get_analytics', ['days' => 7]]), inputTokens: 800, outputTokens: 200));

    $run = startAgentRun($this->owner, 1);
    $entry = AiCreditLedgerEntry::acrossWorkspaces()->sole();
    $balance = aiBalance($this->workspace);

    expect($run->reserved_credits)->toBe(6)
        ->and($run->status)->toBe(AgentRunStatus::Failed)
        ->and($run->stop_reason)->toBe(AgentRun::STOP_INSUFFICIENT_CREDITS)
        ->and($entry->status)->toBe(AiCreditLedgerEntry::STATUS_CHARGED)
        ->and($entry->credits)->toBe(app(AiCredits::class)->creditsFor($run->totalTokens()))
        ->and($run->credits_used)->toBe($entry->credits)
        ->and($balance->text_credits_reserved)->toBe(0)
        ->and($balance->text_credits_used)->toBe($balance->text_credits_limit - 6 + $entry->credits);
});

it('gives back the unused part of the reservation after a normal run', function () {
    $run = startAgentRun($this->owner, 2);
    $entry = AiCreditLedgerEntry::acrossWorkspaces()->sole();

    expect($entry->status)->toBe(AiCreditLedgerEntry::STATUS_CHARGED)
        ->and($entry->credits)->toBeLessThan($entry->reserved_credits)
        ->and(aiBalance($this->workspace)->text_credits_reserved)->toBe(0)
        ->and(aiBalance($this->workspace)->text_credits_used)->toBe($entry->credits)
        ->and($entry->input_tokens)->toBe($run->input_tokens);
});

it('refunds the whole reservation when the driver fails before using anything', function () {
    useAgentDriver(new ScriptedAgentDriver([], throw: fn () => throw new RuntimeException('provider down: secret prompt text')));
    Log::spy();

    $run = startAgentRun($this->owner, 1, 'Goal with PRIVATE words');

    expect($run->status)->toBe(AgentRunStatus::Failed)
        ->and($run->stop_reason)->toBe(AgentRun::STOP_ERROR)
        ->and(AiCreditLedgerEntry::acrossWorkspaces()->sole()->status)->toBe(AiCreditLedgerEntry::STATUS_REFUNDED)
        ->and(aiBalance($this->workspace)->text_credits_reserved)->toBe(0)
        ->and(aiBalance($this->workspace)->text_credits_used)->toBe(0);

    Log::shouldHaveReceived('warning')->once()->withArgs(function (string $message, array $context) use ($run) {
        $all = $message.json_encode($context);

        return $context['agent_run_id'] === $run->id
            && $context['exception'] === RuntimeException::class
            && ! str_contains($all, 'secret') && ! str_contains($all, 'PRIVATE');
    });
});

it('keeps goal and tool text out of logs and the ledger', function () {
    Log::spy();
    useAgentDriver(new ScriptedAgentDriver([
        ['create_draft_post', ['content' => 'TOPSECRET draft text', 'channel_ids' => [$this->facebook->id]]],
        ['generate_caption', ['brief' => 'TOPSECRET brief', 'channel_id' => $this->facebook->id]],
    ]));

    startAgentRun($this->owner, 1, 'TOPSECRET goal');

    $entry = AiCreditLedgerEntry::acrossWorkspaces()->sole();
    expect(json_encode($entry->toArray()))->not->toContain('TOPSECRET')
        ->and($entry->action)->toBe('agent_run');

    Log::shouldNotHaveReceived('warning');
    Log::shouldNotHaveReceived('info');
    Log::shouldNotHaveReceived('error');
});

it('does not release a running run\'s reservation as stale', function () {
    Queue::fake();
    $this->actingAs($this->owner)->post('/agent/runs', ['goal' => 'Winter', 'requested_posts' => 1]);
    $run = AgentRun::acrossWorkspaces()->sole();
    $run->forceFill(['status' => AgentRunStatus::Running])->save();

    $this->travel(12)->minutes();
    expect(app(AiCredits::class)->releaseStale())->toBe(0);

    $this->travel(10)->minutes();
    $this->artisan('agent:release-stale-runs')->assertSuccessful();

    expect($run->fresh()->status)->toBe(AgentRunStatus::Failed)
        ->and(AiCreditLedgerEntry::acrossWorkspaces()->sole()->status)->toBe(AiCreditLedgerEntry::STATUS_REFUNDED)
        ->and(aiBalance($this->workspace)->text_credits_reserved)->toBe(0);
});
