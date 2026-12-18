<?php

use App\Enums\PostStatus;
use App\Enums\PostTargetStatus;
use App\Models\Post;
use App\Models\PostTarget;
use App\Models\User;
use App\Models\Workspace;
use Illuminate\Support\Facades\DB;
use Inertia\Testing\AssertableInertia as Assert;

it('counts signups, workspaces, trials, today’s targets and AI credits', function () {
    $this->travelTo(now()->setTime(12, 0));
    $admin = superAdmin();

    User::factory()->create(['created_at' => now()->subDays(10)]);
    User::factory()->create(['created_at' => now()->subDays(40)]);

    [$pro] = teamWorkspace('pro');
    [$free] = teamWorkspace('free');
    [$idle] = teamWorkspace('starter');
    $idle->forceFill(['trial_ends_at' => now()->addDays(3)])->save();
    $idle->users()->update(['last_login_at' => now()->subDays(60)]);
    $free->owner->forceFill(['last_login_at' => now()->subDay()])->save();
    $pro->forceFill(['suspended_at' => now()])->save();

    $channel = channelIn($pro);
    publishedTarget($channel, now()->subHour());
    publishedTarget($channel, now()->subDays(2));
    $failed = postOn([$channel], PostStatus::Failed, now()->subHour());
    PostTarget::acrossWorkspaces()->where('post_id', $failed->id)->update(['status' => PostTargetStatus::Failed->value]);
    $unknown = postOn([$channel], PostStatus::Publishing, now()->subHour());
    PostTarget::acrossWorkspaces()->where('post_id', $unknown->id)->update(['status' => PostTargetStatus::Unknown->value]);

    aiBalance($pro);
    DB::table('ai_credit_balances')->where('workspace_id', $pro->id)->update(['text_credits_used' => 120, 'text_credits_bonus' => 30]);

    // Users made by teamWorkspace() + the admin: 4 this week; 5 in 30 days.
    $this->actingAs($admin)->get('/admin')->assertOk()->assertInertia(fn (Assert $page) => $page
        ->component('admin/dashboard')
        ->where('stats.signups.days7', 4)
        ->where('stats.signups.days30', 5)
        ->where('stats.workspaces.total', 3)
        ->where('stats.workspaces.byPlan.pro', 1)
        ->where('stats.workspaces.byPlan.free', 1)
        ->where('stats.workspaces.byPlan.starter', 1)
        ->where('stats.workspaces.byPlan.agency', 0)
        ->where('stats.workspaces.active30', 2)
        ->where('stats.workspaces.trials', 1)
        ->where('stats.workspaces.suspended', 1)
        ->where('stats.today.published', 1)
        ->where('stats.today.failed', 1)
        ->where('stats.today.unknown', 1)
        ->where('stats.aiCredits.used', 120)
        ->where('stats.aiCredits.bonus', 30)
        ->has('stats.queues.0.queue'));

    expect(Workspace::count())->toBe(3);
});

it('shows the share of new workspaces that connected a channel and posted within 7 days', function () {
    $this->travelTo(now()->setTime(12, 0));
    $admin = superAdmin();

    $workspace = fn (int $daysAgo) => Workspace::factory()->create(['created_at' => now()->subDays($daysAgo)]);
    $channel = fn (Workspace $w, int $daysAgo) => channelIn($w, attributes: ['created_at' => now()->subDays($daysAgo)]);
    $post = fn (Workspace $w, int $daysAgo) => Post::factory()->create(['workspace_id' => $w->id, 'created_at' => now()->subDays($daysAgo)]);

    // Activated: channel on day 1, post on day 5.
    $a = $workspace(20);
    $channel($a, 19);
    $post($a, 15);
    // Channel only.
    $b = $workspace(10);
    $channel($b, 9);
    // Post in time, channel only after the 7-day window.
    $c = $workspace(30);
    $channel($c, 20);
    $post($c, 28);
    // Outside the cohort: too new to judge, and too old.
    $channel($workspace(3), 2);
    $post($workspace(50), 49);

    $this->actingAs($admin)->get('/admin')->assertOk()->assertInertia(fn (Assert $page) => $page
        ->where('stats.activation.window_days', 7)
        ->where('stats.activation.cohort', 3)
        ->where('stats.activation.channel', 2)
        ->where('stats.activation.post', 2)
        ->where('stats.activation.activated', 1)
        ->where('stats.activation.rate', 33.3)
        ->where('stats.activation.channel_rate', 66.7));
});

it('shows no activation rate without new workspaces', function () {
    $this->actingAs(superAdmin())->get('/admin')->assertInertia(fn (Assert $page) => $page
        ->where('stats.activation.cohort', 0)
        ->where('stats.activation.rate', null));
});
