<?php

use App\Enums\AgentRunStatus;
use App\Enums\PostStatus;
use App\Enums\SocialProvider;
use App\Models\AdminAuditLog;
use App\Models\AgentRun;
use App\Models\User;
use App\Models\Workspace;
use App\Services\Billing\BillingSync;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Notification;

beforeEach(function () {
    Notification::fake();
    $this->admin = superAdmin();
    [$this->workspace, $this->owner] = teamWorkspace('starter');
    $this->member = User::factory()->unverified()->create();
});

/**
 * Every action: [HTTP method, route name, subject ('user' | 'workspace' | 'post'),
 * extra payload, expected audit action, setup].
 */
dataset('admin actions', [
    'resend verification' => ['POST', 'admin.users.resend-verification', 'member', [], 'user.resend_verification', null],
    'suspend user' => ['POST', 'admin.users.suspend', 'member', [], 'user.suspend', null],
    'unsuspend user' => ['POST', 'admin.users.unsuspend', 'member', [], 'user.unsuspend', fn () => test()->member->forceFill(['suspended_at' => now()])->save()],
    'delete user' => ['DELETE', 'admin.users.destroy', 'member', [], 'user.delete', null],
    'impersonate' => ['POST', 'admin.users.impersonate', 'owner', [], 'user.impersonate.start', null],
    'plan override' => ['POST', 'admin.workspaces.plan-override', 'workspace', ['plan' => 'pro', 'ends_at' => '+10 days'], 'workspace.plan_override', null],
    'clear override' => ['DELETE', 'admin.workspaces.plan-override.clear', 'workspace', [], 'workspace.plan_override_cleared', fn () => app(BillingSync::class)->overridePlan(test()->workspace, 'pro', now()->addDays(3))],
    'extend trial' => ['POST', 'admin.workspaces.trial', 'workspace', ['days' => 7], 'workspace.trial_extend', null],
    'ai credits' => ['POST', 'admin.workspaces.ai-credits', 'workspace', ['credits' => 50], 'workspace.ai_credits_grant', null],
    'pause agent' => ['POST', 'admin.workspaces.agent.pause', 'workspace', [], 'workspace.agent_pause', null],
    'resume agent' => ['POST', 'admin.workspaces.agent.resume', 'workspace', [], 'workspace.agent_resume', fn () => test()->workspace->forceFill(['agent_paused' => true])->save()],
    'suspend workspace' => ['POST', 'admin.workspaces.suspend', 'workspace', [], 'workspace.suspend', null],
    'unsuspend workspace' => ['POST', 'admin.workspaces.unsuspend', 'workspace', [], 'workspace.unsuspend', fn () => test()->workspace->forceFill(['suspended_at' => now()])->save()],
    'delete workspace' => ['DELETE', 'admin.workspaces.destroy', 'workspace', [], 'workspace.delete', null],
    'view post content' => ['POST', 'admin.posts.content', 'post', [], 'post.view_content', null],
]);

function actionSubject(string $kind): Model
{
    return match ($kind) {
        'member' => test()->member,
        'owner' => test()->owner,
        'workspace' => test()->workspace,
        'post' => postOn([channelIn(test()->workspace)], PostStatus::Failed, now()->subHour()),
    };
}

function actionPayload(array $extra): array
{
    if (isset($extra['ends_at'])) {
        $extra['ends_at'] = now()->modify($extra['ends_at'])->toDateString();
    }

    return $extra;
}

it('writes exactly one audit row per action', function (string $method, string $route, string $kind, array $extra, string $action, ?Closure $setup) {
    $setup?->call($this);
    $subject = actionSubject($kind);

    $response = $this->actingAs($this->admin)
        ->withHeader('User-Agent', 'AdminTest/1.0')
        ->json($method, route($route, $subject), ['reason' => 'Support ticket #991', ...actionPayload($extra)]);

    expect($response->status())->toBeLessThan(400, $response->getContent());

    $rows = auditRows();
    expect($rows)->toHaveCount(1);

    $row = $rows->first();
    expect($row->action)->toBe($action)
        ->and($row->admin_id)->toBe($this->admin->id)
        ->and($row->admin_email)->toBe($this->admin->email)
        ->and($row->subject_type)->toBe($kind === 'member' || $kind === 'owner' ? 'user' : $kind)
        ->and($row->subject_id)->toBe($subject->getKey())
        ->and($row->subject_label)->not->toBeNull()
        ->and($row->reason)->toBe('Support ticket #991')
        ->and($row->ip)->toBe('127.0.0.1')
        ->and($row->user_agent)->toBe('AdminTest/1.0')
        ->and($row->created_at)->not->toBeNull();
})->with('admin actions');

it('refuses every action without a reason (422, nothing changes, no audit row)', function (string $method, string $route, string $kind, array $extra, string $action, ?Closure $setup) {
    $setup?->call($this);
    $subject = actionSubject($kind);
    $before = [User::count(), Workspace::count(), $this->workspace->fresh()?->getAttributes()];

    $this->actingAs($this->admin)->json($method, route($route, $subject), actionPayload($extra))
        ->assertStatus(422)
        ->assertJsonValidationErrors('reason');

    $this->actingAs($this->admin)->json($method, route($route, $subject), ['reason' => 'no', ...actionPayload($extra)])
        ->assertStatus(422)
        ->assertJsonValidationErrors('reason');

    expect(auditRows())->toHaveCount(0)
        ->and([User::count(), Workspace::count(), $this->workspace->fresh()?->getAttributes()])->toBe($before);
    $this->assertAuthenticatedAs($this->admin);
})->with('admin actions');

it('keeps the audit log append-only', function () {
    $this->actingAs($this->admin)->post(route('admin.workspaces.suspend', $this->workspace), ['reason' => 'Spam reports']);
    $row = auditRows()->sole();

    expect(fn () => $row->update(['reason' => 'changed']))->toThrow(LogicException::class)
        ->and(fn () => $row->delete())->toThrow(LogicException::class)
        ->and(AdminAuditLog::query()->sole()->reason)->toBe('Spam reports');
});

it('shows the audit log to super admins only', function () {
    $this->actingAs($this->admin)->post(route('admin.workspaces.suspend', $this->workspace), ['reason' => 'Spam reports']);

    $this->actingAs($this->admin)->get('/admin/audit-log?action=workspace.suspend')
        ->assertOk()
        ->assertInertia(fn ($page) => $page->component('admin/audit-log')
            ->where('logs.total', 1)
            ->where('logs.data.0.reason', 'Spam reports')
            ->where('logs.data.0.subject_label', $this->workspace->name));

    $this->actingAs($this->owner)->get('/admin/audit-log')->assertNotFound();
});

it('suspends a user: logged out everywhere and no login', function () {
    $user = User::factory()->create(['password' => 'password', 'remember_token' => 'old-token']);
    DB::table('sessions')->insert(['id' => 'sess-1', 'user_id' => $user->id, 'payload' => '', 'last_activity' => time()]);

    $this->actingAs($this->admin)->post(route('admin.users.suspend', $user), ['reason' => 'Account takeover suspected'])->assertRedirect();

    $user->refresh();
    expect($user->suspended_at)->not->toBeNull()
        ->and($user->remember_token)->not->toBe('old-token')
        ->and(DB::table('sessions')->where('user_id', $user->id)->count())->toBe(0)
        ->and(auditRows('user.suspend')->sole()->metadata)->toBe(['sessions_removed' => 1]);

    // A session that is still open (redis, cookie) is logged out on its next request.
    $this->actingAs($user)->get('/dashboard')->assertRedirect(route('login'));
    $this->assertGuest();

    // And they can't log in.
    $this->post('/login', ['email' => $user->email, 'password' => 'password'])->assertSessionHasErrors('email');
    $this->assertGuest();

    $this->actingAs($this->admin)->post(route('admin.users.unsuspend', $user), ['reason' => 'Owner verified by phone']);
    auth()->logout();
    $this->post('/login', ['email' => $user->email, 'password' => 'password'])->assertSessionHasNoErrors();
    $this->assertAuthenticatedAs($user->fresh());
});

it('does not let an admin suspend or delete a super admin', function () {
    $other = superAdmin();

    $this->actingAs($this->admin)->postJson(route('admin.users.suspend', $other), ['reason' => 'Testing it'])->assertStatus(422);
    $this->actingAs($this->admin)->deleteJson(route('admin.users.destroy', $this->admin), ['reason' => 'Testing it'])->assertStatus(422);

    expect(auditRows())->toHaveCount(0);
});

it('deletes a user through AccountEraser, which still refuses billing owners', function () {
    $this->actingAs($this->admin)->deleteJson(route('admin.users.destroy', $this->owner), ['reason' => 'GDPR request'])
        ->assertStatus(422)
        ->assertJsonValidationErrors('account');
    expect($this->owner->fresh())->not->toBeNull()
        ->and(auditRows())->toHaveCount(0);

    $this->actingAs($this->admin)->delete(route('admin.users.destroy', $this->member), ['reason' => 'GDPR request'])
        ->assertRedirect(route('admin.users.index'));
    expect(User::find($this->member->id))->toBeNull()
        ->and(auditRows('user.delete')->sole()->subject_label)->toBe($this->member->email);
});

it('deletes a workspace through WorkspaceEraser', function () {
    channelIn($this->workspace, SocialProvider::Facebook);

    $this->actingAs($this->admin)->delete(route('admin.workspaces.destroy', $this->workspace), ['reason' => 'Owner asked by email'])
        ->assertRedirect(route('admin.workspaces.index'));

    expect(Workspace::find($this->workspace->id))->toBeNull()
        ->and(auditRows('workspace.delete')->sole()->subject_label)->toBe($this->workspace->name);
});

it('extends the trial and gives the trial plan', function () {
    $this->actingAs($this->admin)->post(route('admin.workspaces.trial', $this->workspace), ['reason' => 'Sales call', 'days' => 10]);

    $workspace = $this->workspace->fresh();
    expect($workspace->trial_ends_at->toDateString())->toBe(now()->addDays(10)->toDateString())
        ->and($workspace->plan)->toBe('pro');

    // An extension of a running trial adds to its end.
    $this->actingAs($this->admin)->post(route('admin.workspaces.trial', $this->workspace), ['reason' => 'Sales call', 'days' => 5]);
    expect($this->workspace->fresh()->trial_ends_at->toDateString())->toBe(now()->addDays(15)->toDateString());
});

it('grants bonus AI credits for this month only', function () {
    $limit = aiBalance($this->workspace)->text_credits_limit;

    $this->actingAs($this->admin)->post(route('admin.workspaces.ai-credits', $this->workspace), ['reason' => 'Launch week', 'credits' => 250]);
    expect(aiBalance($this->workspace)->text_credits_limit)->toBe($limit + 250);

    // The plan changing later keeps the bonus on top.
    $this->workspace->forceFill(['plan' => 'pro'])->save();
    expect(aiBalance($this->workspace->fresh())->text_credits_limit)->toBe(config('plans.plans.pro.ai.text_credits') + 250);

    // Next month: plan credits only.
    $this->travelTo(now()->startOfMonth()->addMonth()->addDay());
    expect(aiBalance($this->workspace->fresh())->text_credits_limit)->toBe(config('plans.plans.pro.ai.text_credits'));
});

it('pauses the agent through the kill switch', function () {
    $run = AgentRun::factory()->create(['workspace_id' => $this->workspace->id, 'user_id' => $this->owner->id, 'status' => AgentRunStatus::Running]);

    $this->actingAs($this->admin)->post(route('admin.workspaces.agent.pause', $this->workspace), ['reason' => 'Agent spamming']);

    expect($this->workspace->fresh()->agent_paused)->toBeTrue()
        ->and(AgentRun::acrossWorkspaces()->find($run->id)->status)->toBe(AgentRunStatus::Cancelled);
});

it('searches users and workspaces case-insensitively', function () {
    User::factory()->create(['email' => 'Rahim.Bakery@example.com', 'name' => 'Rahim Uddin']);
    [$ws] = teamWorkspace('free');
    $ws->forceFill(['name' => 'Dhaka Sweets Co'])->save();

    $this->actingAs($this->admin)->get('/admin/users?q=rahim.bak')->assertInertia(fn ($page) => $page
        ->where('users.total', 1)->where('users.data.0.email', 'Rahim.Bakery@example.com'));
    $this->actingAs($this->admin)->get('/admin/users?q=UDDIN')->assertInertia(fn ($page) => $page->where('users.total', 1));
    $this->actingAs($this->admin)->get('/admin/users?q=100%25')->assertInertia(fn ($page) => $page->where('users.total', 0));

    $this->actingAs($this->admin)->get('/admin/workspaces?q=dhaka sw')->assertInertia(fn ($page) => $page
        ->where('workspaces.total', 1)->where('workspaces.data.0.name', 'Dhaka Sweets Co'));
    $this->actingAs($this->admin)->get('/admin/workspaces?q='.urlencode($this->owner->email))->assertInertia(fn ($page) => $page
        ->where('workspaces.data.0.id', $this->workspace->id));
});

it('shows user detail with workspaces, role, 2FA and last login', function () {
    $this->owner->forceFill(['last_login_at' => now()->subDay(), 'last_login_ip' => '203.0.113.9'])->save();

    $this->actingAs($this->admin)->get(route('admin.users.show', $this->owner))->assertInertia(fn ($page) => $page
        ->component('admin/users/show')
        ->where('user.email', $this->owner->email)
        ->where('user.two_factor', false)
        ->where('user.last_login_ip', '203.0.113.9')
        ->where('workspaces.0.id', $this->workspace->id)
        ->where('workspaces.0.role', 'owner')
        ->where('workspaces.0.billing_owner', true));
});
