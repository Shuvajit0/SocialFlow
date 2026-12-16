<?php

use App\Enums\SocialProvider;
use App\Models\AgentRun;
use App\Models\AgentStep;
use App\Models\BrandExample;
use App\Models\Channel;
use App\Models\Post;
use App\Models\PostTarget;
use App\Services\Agent\BrandExamples;
use App\Support\CurrentWorkspace;
use Tests\Support\ScriptedAgentDriver;

beforeEach(function () {
    [$this->workspace, $this->owner] = teamWorkspace('pro');
    $this->channel = channelIn($this->workspace, SocialProvider::Facebook);
    $this->examples = app(BrandExamples::class);
});

afterEach(fn () => useAgentDriver(null));

function exampleText(PostTarget $target, string $text): void
{
    Post::acrossWorkspaces()->findOrFail($target->post_id)->forceFill(['content' => $text])->save();
}

function refreshExamples(Channel $channel): int
{
    return app(CurrentWorkspace::class)->runAs($channel->workspace_id, fn () => app(BrandExamples::class)->refresh($channel));
}

it('picks examples by engagement rate, not raw likes', function () {
    // Big audience, many likes, low rate (1%).
    $big = insightPost($this->channel, now()->subDays(20)->toDateTimeString(), ['likes' => 500, 'reach' => 50000]);
    exampleText($big, 'Big reach post');
    // Small audience, fewer likes, high rate (20%).
    $small = insightPost($this->channel, now()->subDays(19)->toDateTimeString(), ['likes' => 40, 'comments' => 10, 'shares' => 10, 'reach' => 300]);
    exampleText($small, 'Small but loved post');
    // No reach: no rate, never picked.
    $none = insightPost($this->channel, now()->subDays(18)->toDateTimeString(), ['likes' => 99, 'reach' => 0]);

    expect(refreshExamples($this->channel))->toBe(2);

    $rows = BrandExample::acrossWorkspaces()->orderByDesc('engagement_rate')->get();
    expect($rows->pluck('content_snapshot')->all())->toBe(['Small but loved post', 'Big reach post'])
        ->and($rows->first()->engagement_rate)->toBe(0.2)
        ->and($rows->pluck('post_target_id')->all())->not->toContain($none->id);
});

it('keeps at most 10 per channel, separately per channel', function () {
    $linkedin = channelIn($this->workspace, SocialProvider::LinkedIn);

    foreach (range(1, 12) as $i) {
        insightPost($this->channel, now()->subDays(8 + $i)->toDateTimeString(), ['likes' => $i, 'reach' => 100]);
    }
    insightPost($linkedin, now()->subDays(13)->toDateTimeString(), ['likes' => 5, 'reach' => 100]);

    refreshExamples($this->channel);
    refreshExamples($linkedin);

    expect(BrandExample::acrossWorkspaces()->where('channel_id', $this->channel->id)->count())->toBe(10)
        ->and((float) BrandExample::acrossWorkspaces()->where('channel_id', $this->channel->id)->min('engagement_rate'))->toBe(0.03)
        ->and(BrandExample::acrossWorkspaces()->where('channel_id', $linkedin->id)->count())->toBe(1);
});

it('keeps pinned examples through a refresh and never picks excluded ones again', function () {
    $low = insightPost($this->channel, now()->subDays(30)->toDateTimeString(), ['likes' => 1, 'reach' => 100]);
    $high = insightPost($this->channel, now()->subDays(25)->toDateTimeString(), ['likes' => 50, 'reach' => 100]);
    refreshExamples($this->channel);

    $lowExample = BrandExample::acrossWorkspaces()->where('post_target_id', $low->id)->sole();
    $highExample = BrandExample::acrossWorkspaces()->where('post_target_id', $high->id)->sole();

    app(CurrentWorkspace::class)->runAs($this->workspace, function () use ($lowExample, $highExample) {
        $this->examples->pin($lowExample);
        $this->examples->exclude($highExample);
    });

    // Ten better posts arrive.
    foreach (range(1, 10) as $i) {
        insightPost($this->channel, now()->subDays(8 + $i)->toDateTimeString(), ['likes' => 20 + $i, 'reach' => 100]);
    }
    refreshExamples($this->channel);

    $rows = BrandExample::acrossWorkspaces()->where('channel_id', $this->channel->id)->get();
    expect($rows->where('excluded', false))->toHaveCount(10)
        ->and($rows->firstWhere('post_target_id', $low->id)->source)->toBe(BrandExample::SOURCE_PINNED)
        ->and($rows->firstWhere('post_target_id', $high->id)->excluded)->toBeTrue();

    // Snapshots survive the post being deleted on the platform side.
    Post::acrossWorkspaces()->whereKey($low->post_id)->delete();
    expect(BrandExample::acrossWorkspaces()->find($lowExample->id)?->content_snapshot)->not->toBeNull();
});

it('lets owners paste examples and gives the agent pinned ones first', function () {
    $this->actingAs($this->owner)->post('/workspace/settings/brand-examples', ['channel_id' => $this->channel->id, 'text' => 'Our pasted favourite post'])
        ->assertSessionHasNoErrors();

    insightPost($this->channel, now()->subDays(12)->toDateTimeString(), ['likes' => 90, 'reach' => 100]);
    $this->actingAs($this->owner)->post('/workspace/settings/brand-examples/refresh')->assertSessionHasNoErrors();

    $driver = new ScriptedAgentDriver([['get_brand_profile', ['channel_id' => $this->channel->id]]]);
    useAgentDriver($driver);
    startAgentRun($this->owner, 1);

    $examples = $driver->results[0]['examples'];
    expect($examples)->toHaveCount(2)
        ->and($examples[0]['text'])->toBe('Our pasted favourite post');
});

it('limits pasted examples and refuses another workspace\'s channel', function () {
    [$other] = teamWorkspace('pro');
    $foreign = channelIn($other);

    $this->actingAs($this->owner)->post('/workspace/settings/brand-examples', ['channel_id' => $foreign->id, 'text' => 'x'])
        ->assertSessionHasErrors('channel_id');

    foreach (range(1, 5) as $i) {
        $this->actingAs($this->owner)->post('/workspace/settings/brand-examples', ['channel_id' => $this->channel->id, 'text' => "Example {$i}"])->assertSessionHasNoErrors();
    }

    $this->actingAs($this->owner)->post('/workspace/settings/brand-examples', ['channel_id' => $this->channel->id, 'text' => 'Sixth'])
        ->assertSessionHasErrors('text');
});

it('runs the weekly refresh command for every workspace', function () {
    [$other] = teamWorkspace('pro');
    $foreign = channelIn($other);
    insightPost($this->channel, now()->subDays(12)->toDateTimeString(), ['likes' => 5, 'reach' => 100]);
    insightPost($foreign, now()->subDays(12)->toDateTimeString(), ['likes' => 5, 'reach' => 100]);

    $this->artisan('brand-examples:refresh')->assertSuccessful();

    expect(BrandExample::acrossWorkspaces()->where('workspace_id', $this->workspace->id)->count())->toBe(1)
        ->and(BrandExample::acrossWorkspaces()->where('workspace_id', $other->id)->count())->toBe(1);
});

it('clears old step input and output but keeps the run summary', function () {
    $run = startAgentRun($this->owner, 1);
    $steps = AgentStep::acrossWorkspaces()->where('agent_run_id', $run->id)->count();

    $this->travel(91)->days();
    $fresh = startAgentRun($this->owner, 1);

    $this->artisan('agent:prune')->assertSuccessful();

    expect(AgentStep::acrossWorkspaces()->where('agent_run_id', $run->id)->whereNotNull('input')->count())->toBe(0)
        ->and(AgentStep::acrossWorkspaces()->where('agent_run_id', $run->id)->whereNotNull('output')->count())->toBe(0)
        ->and(AgentStep::acrossWorkspaces()->where('agent_run_id', $run->id)->count())->toBe($steps)
        ->and(AgentStep::acrossWorkspaces()->where('agent_run_id', $fresh->id)->whereNotNull('output')->count())->toBeGreaterThan(0)
        ->and(AgentRun::acrossWorkspaces()->find($run->id)->goal)->not->toBe('');
});
