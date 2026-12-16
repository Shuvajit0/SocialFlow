<?php

use App\Enums\NotificationType;
use App\Enums\WorkspaceRole;
use App\Models\User;
use App\Models\Workspace;
use App\Notifications\ChannelNeedsReconnectNotification;
use App\Notifications\MediaExpiringDigestNotification;
use App\Notifications\PostApprovedNotification;
use App\Notifications\PostCommentsDigestNotification;
use App\Notifications\PostRejectedNotification;
use App\Notifications\PostSubmittedForApprovalNotification;
use App\Notifications\PublishNeedsAttentionNotification;
use App\Support\NotificationPreferences;
use Illuminate\Support\Facades\Broadcast;
use Illuminate\Support\Facades\DB;
use Inertia\Testing\AssertableInertia as Assert;

beforeEach(function () {
    $this->user = User::factory()->withWorkspace()->create();
    $this->home = $this->user->currentWorkspace;
    $this->other = User::factory()->withWorkspace()->create()->currentWorkspace;
    $this->other->addMember($this->user, WorkspaceRole::Approver);
});

/**
 * Sends a real (sync, database) approval request to $user from $workspace.
 */
function notifyFrom(User $user, Workspace $workspace, string $excerpt = 'Hello'): void
{
    $user->notify(new PostSubmittedForApprovalNotification($workspace->id, $workspace->name, 'Ana', 1, $excerpt));
}

it('stores notifications with their workspace', function () {
    notifyFrom($this->user, $this->other);

    $row = DB::table('notifications')->sole();
    expect($row->workspace_id)->toBe($this->other->id)
        ->and($row->notifiable_id)->toBe($this->user->id)
        ->and(json_decode($row->data, true))->toMatchArray([
            'type' => 'approval_requested',
            'workspace_id' => $this->other->id,
            'workspace_name' => $this->other->name,
            'url' => '/approvals',
        ]);
});

it('shares the bell state with every page', function () {
    notifyFrom($this->user, $this->home);
    notifyFrom($this->user, $this->other);

    $this->actingAs($this->user)->get(route('dashboard'))
        ->assertInertia(fn (Assert $page) => $page
            ->where('notifications.unread', 2)
            ->has('notifications.recent', 2)
            ->where('notifications.pollSeconds', config('notifications.poll_seconds'))
            ->where('notifications.realtime', false));
});

it('returns only the caller\'s notifications from the summary endpoint', function () {
    $stranger = User::factory()->withWorkspace()->create();
    notifyFrom($stranger, $stranger->currentWorkspace, 'Not yours');
    notifyFrom($this->user, $this->home, 'Mine');
    notifyFrom($this->user, $this->other, 'Mine too');

    $this->actingAs($this->user)->getJson(route('notifications.summary'))
        ->assertOk()
        ->assertJsonPath('unread', 2)
        ->assertJsonCount(2, 'recent')
        ->assertDontSee('Not yours')
        ->assertJsonFragment(['workspace_name' => $this->other->name]);

    $this->actingAs($stranger)->getJson(route('notifications.summary'))
        ->assertJsonPath('unread', 1)
        ->assertDontSee('Mine');
});

it('requires login for the summary', function () {
    $this->getJson(route('notifications.summary'))->assertUnauthorized();
});

it('switches workspace when opening a notification from another workspace', function () {
    expect($this->user->current_workspace_id)->toBe($this->home->id);
    notifyFrom($this->user, $this->other);
    $id = $this->user->notifications()->sole()->id;

    $this->actingAs($this->user)->get(route('notifications.open', $id))
        ->assertRedirect('/approvals');

    expect($this->user->fresh()->current_workspace_id)->toBe($this->other->id)
        ->and($this->user->notifications()->sole()->read_at)->not->toBeNull();

    // The approvals page now opens in the other workspace.
    $this->actingAs($this->user->fresh())->get('/approvals')->assertOk();
});

it('does not switch into a workspace the user left', function () {
    $third = User::factory()->withWorkspace()->create()->currentWorkspace;
    // Written directly: removal would have deleted it.
    $this->user->notifications()->create([
        'id' => (string) Str::uuid(),
        'type' => PostApprovedNotification::class,
        'data' => ['workspace_id' => $third->id, 'url' => '/posts/1', 'title' => 'x'],
    ]);
    $id = $this->user->notifications()->sole()->id;

    $this->actingAs($this->user)->get(route('notifications.open', $id))
        ->assertRedirect(route('notifications.index'));

    expect($this->user->fresh()->current_workspace_id)->toBe($this->home->id);
});

it('never redirects off-site', function () {
    $this->user->notifications()->create([
        'id' => (string) Str::uuid(),
        'type' => PostApprovedNotification::class,
        'data' => ['workspace_id' => $this->home->id, 'url' => '//evil.example/x'],
    ]);

    $this->actingAs($this->user)->get(route('notifications.open', $this->user->notifications()->sole()->id))
        ->assertRedirect(route('dashboard', absolute: false));
});

it('cannot open, or mark read, someone else\'s notification', function () {
    $stranger = User::factory()->withWorkspace()->create();
    notifyFrom($stranger, $stranger->currentWorkspace);
    $id = $stranger->notifications()->sole()->id;

    $this->actingAs($this->user)->get(route('notifications.open', $id))->assertNotFound();
    $this->actingAs($this->user)->postJson(route('notifications.read', $id))->assertNotFound();
    expect($stranger->unreadNotifications()->count())->toBe(1);
});

it('marks one, or all, as read', function () {
    notifyFrom($this->user, $this->home);
    notifyFrom($this->user, $this->other);
    $first = $this->user->notifications()->first();

    $this->actingAs($this->user)->postJson(route('notifications.read', $first->id))
        ->assertOk()->assertJsonPath('unread', 1);

    $this->actingAs($this->user)->postJson(route('notifications.read-all'))
        ->assertOk()->assertJsonPath('unread', 0);
});

it('lists notifications on a paginated page', function () {
    foreach (range(1, 25) as $i) {
        notifyFrom($this->user, $this->other, "Post {$i}");
    }

    $this->actingAs($this->user)->get(route('notifications.index'))
        ->assertInertia(fn (Assert $page) => $page
            ->component('notifications/index')
            ->has('notifications.data', 20)
            ->where('notifications.data.0.workspace_name', $this->other->name)
            ->where('notifications.last_page', 2));
});

it('removes a member\'s notifications from that workspace only', function () {
    $owner = $this->other->owner;
    notifyFrom($this->user, $this->home, 'Home one');
    notifyFrom($this->user, $this->other, 'Other one');
    notifyFrom($owner, $this->other, 'Owner keeps this');

    $this->actingAs($owner)->delete(route('members.destroy', $this->user))->assertRedirect();

    $this->actingAs($this->user->fresh())->getJson(route('notifications.summary'))
        ->assertJsonPath('unread', 1)
        ->assertJsonPath('recent.0.workspace_id', $this->home->id)
        ->assertDontSee('Other one');

    expect($owner->notifications()->count())->toBe(1);
});

it('removes notifications of a deleted workspace', function () {
    notifyFrom($this->user, $this->home);
    notifyFrom($this->user, $this->other);

    $this->other->delete();

    expect($this->user->notifications()->count())->toBe(1);
});

it('saves email preferences per type', function () {
    $this->actingAs($this->user)->get(route('notifications.settings.edit'))
        ->assertInertia(fn (Assert $page) => $page
            ->component('settings/notifications')
            // The scheduled report is turned off per workspace, not here.
            ->has('types', count(NotificationType::configurableCases()))
            ->where('types.0.key', 'approval_requested')
            ->where('types.0.email', true));

    $this->actingAs($this->user)->put(route('notifications.settings.update'), [
        'email' => ['approval_requested' => false, 'post_commented' => true],
    ])->assertRedirect(route('notifications.settings.edit'));

    $user = $this->user->fresh();
    expect(NotificationPreferences::wantsEmail($user, NotificationType::ApprovalRequested))->toBeFalse()
        ->and(NotificationPreferences::wantsEmail($user, NotificationType::PostCommented))->toBeTrue()
        ->and(NotificationPreferences::wantsEmail($user, NotificationType::PostRejected))->toBeFalse()
        ->and(NotificationPreferences::wantsEmail($user, NotificationType::ScheduledReport))->toBeTrue();
});

it('rejects unknown preference keys', function () {
    $this->actingAs($this->user)->put(route('notifications.settings.update'), ['email' => ['nope' => true]])
        ->assertStatus(422);
});

it('adds a "Manage email notifications" link to every mail', function ($notification) {
    $html = (string) $notification->toMail($this->user)->render();

    expect($html)->toContain('Manage email notifications')
        ->toContain(route('notifications.settings.edit'));
})->with([
    'approval request' => fn () => new PostSubmittedForApprovalNotification(1, 'W', 'Ana', 1, 'Hi'),
    'approved' => fn () => new PostApprovedNotification(1, 'W', 'Ana', 1, 'Hi'),
    'rejected' => fn () => new PostRejectedNotification(1, 'W', 'Ana', 1, 'Hi', 'Too long'),
    'comment digest' => fn () => new PostCommentsDigestNotification(1, 'W', 1, 'Hi', [['author' => 'Ana', 'body' => 'Yes']]),
    'reconnect' => fn () => new ChannelNeedsReconnectNotification(1, 'W', 1, 'Page', 'Facebook', 'Expired'),
    'publish failed' => fn () => new PublishNeedsAttentionNotification(1, 'W', 1, 'Hi', 'failed', 'Boom'),
    'media digest' => fn () => new MediaExpiringDigestNotification(1, 'W', ['a.jpg'], 'Dec 20, 2026'),
]);

describe('broadcast channel auth', function () {
    beforeEach(function () {
        config([
            'broadcasting.default' => 'reverb',
            'broadcasting.connections.reverb.key' => 'test-key',
            'broadcasting.connections.reverb.secret' => 'test-secret',
            'broadcasting.connections.reverb.app_id' => 'test-app',
        ]);
        Broadcast::forgetDrivers();
        require base_path('routes/channels.php');
    });

    it('lets a user listen to their own channel', function () {
        $this->actingAs($this->user)->post('/broadcasting/auth', [
            'socket_id' => '1234.5678',
            'channel_name' => 'private-App.Models.User.'.$this->user->id,
        ])->assertOk()->assertJsonStructure(['auth']);
    });

    it('forbids another user\'s channel', function () {
        $stranger = User::factory()->create();

        $this->actingAs($this->user)->post('/broadcasting/auth', [
            'socket_id' => '1234.5678',
            'channel_name' => 'private-App.Models.User.'.$stranger->id,
        ])->assertForbidden();
    });

    it('forbids guests', function () {
        $this->post('/broadcasting/auth', [
            'socket_id' => '1234.5678',
            'channel_name' => 'private-App.Models.User.'.$this->user->id,
        ])->assertForbidden();
    });

    it('broadcasts notifications only when Reverb is on', function () {
        $n = new PostApprovedNotification($this->home->id, 'W', 'Ana', 1, 'Hi');
        expect($n->via($this->user))->toContain('broadcast');

        config(['broadcasting.default' => 'log']);
        expect($n->via($this->user))->not->toContain('broadcast');
    });
});
