<?php

use App\Enums\PostStatus;
use App\Enums\SocialProvider;
use App\Enums\WorkspaceRole;
use App\Models\User;
use Inertia\Testing\AssertableInertia as Assert;

beforeEach(function () {
    $this->admin = superAdmin();
    [$this->workspace, $this->owner] = teamWorkspace('pro');
    $this->channel = channelIn($this->workspace, SocialProvider::Facebook);
});

function enableWriteMode(string $reason = 'Customer asked us to fix a post'): void
{
    test()->post(route('admin.impersonate.write-mode'), ['reason' => $reason])->assertRedirect();
}

it('needs a reason', function () {
    $this->actingAs($this->admin)->postJson(route('admin.users.impersonate', $this->owner), [])->assertStatus(422)->assertJsonValidationErrors('reason');
    $this->actingAs($this->admin)->postJson(route('admin.users.impersonate', $this->owner), ['reason' => ' '])->assertStatus(422);

    expect(auditRows())->toHaveCount(0);
    $this->assertAuthenticatedAs($this->admin);
});

it('never impersonates another super admin', function () {
    $other = superAdmin();

    impersonate($this->admin, $other)->assertForbidden();
    impersonate($this->admin, $this->admin)->assertForbidden();

    $this->assertAuthenticatedAs($this->admin);
    expect(auditRows())->toHaveCount(0);
});

it('switches to the user, audits it and shows the banner', function () {
    $before = session()->getId();

    impersonate($this->admin, $this->owner, 'Ticket 42: calendar looks empty')->assertRedirect(route('dashboard'));

    $this->assertAuthenticatedAs($this->owner);
    expect(session()->getId())->not->toBe($before);

    $row = auditRows('user.impersonate.start')->sole();
    expect($row->admin_id)->toBe($this->admin->id)
        ->and($row->subject_type)->toBe('user')
        ->and($row->subject_id)->toBe($this->owner->id)
        ->and($row->reason)->toBe('Ticket 42: calendar looks empty')
        ->and($row->ip)->toBe('127.0.0.1');

    $this->get('/dashboard')->assertOk()->assertInertia(fn (Assert $page) => $page
        ->where('impersonation.name', $this->owner->name)
        ->where('impersonation.email', $this->owner->email)
        ->where('impersonation.writeMode', false)
        ->where('impersonation.endsAt', fn ($ends) => $ends !== null));
});

it('is read-only until write mode is turned on', function () {
    requireApproval($this->workspace);
    $editor = memberOf($this->workspace, WorkspaceRole::Editor);
    $pending = pendingPost([$this->channel], $editor);

    impersonate($this->admin, $this->owner);

    $this->post('/posts', postPayload([$this->channel], ['action' => 'publish_now']))->assertForbidden();
    $this->postJson(route('posts.approve', $pending), ['post_version' => freshPost($pending)->version()])->assertForbidden();
    $this->post('/invitations', ['email' => 'new@example.com', 'role' => 'editor'])->assertForbidden();
    $this->put('/workspace/settings', ['name' => 'Renamed'])->assertForbidden();

    expect(freshPost($pending)->status)->toBe(PostStatus::PendingApproval);
    expect($this->workspace->fresh()->name)->not->toBe('Renamed');

    // Reading still works.
    $this->get('/posts')->assertOk();
    $this->get('/calendar')->assertOk();
});

it('needs a new reason for write mode, then audits every write without content', function () {
    requireApproval($this->workspace);
    $editor = memberOf($this->workspace, WorkspaceRole::Editor);
    $pending = pendingPost([$this->channel], $editor, attributes: ['content' => 'Secret launch copy for the winter menu']);

    impersonate($this->admin, $this->owner);

    $this->postJson(route('admin.impersonate.write-mode'), [])->assertStatus(422)->assertJsonValidationErrors('reason');
    expect(auditRows('user.impersonate.write_enabled'))->toHaveCount(0);

    enableWriteMode('Customer asked us to approve their post');

    $enabled = auditRows('user.impersonate.write_enabled')->sole();
    expect($enabled->admin_id)->toBe($this->admin->id)
        ->and($enabled->subject_id)->toBe($this->owner->id)
        ->and($enabled->reason)->toBe('Customer asked us to approve their post');

    $this->get('/dashboard')->assertInertia(fn (Assert $page) => $page->where('impersonation.writeMode', true));

    $this->post('/posts', postPayload([$this->channel], ['action' => 'publish_now', 'content' => 'Another secret text']))->assertRedirect();
    $this->postJson(route('posts.approve', $pending), ['post_version' => freshPost($pending)->version()])->assertOk();
    $this->post('/invitations', ['email' => 'new@example.com', 'role' => 'editor'])->assertRedirect();

    $requests = auditRows('user.impersonate.request');
    expect($requests)->toHaveCount(3)
        ->and($requests->pluck('metadata.route')->all())->toBe(['posts.store', 'posts.approve', 'invitations.store'])
        ->and($requests[1]->metadata['parameters'])->toBe(['post' => $pending->id])
        ->and($requests->every(fn ($row) => $row->admin_id === $this->admin->id && $row->subject_id === $this->owner->id))->toBeTrue();

    $stored = json_encode($requests->map->getAttributes()->all());
    expect($stored)->not->toContain('secret')
        ->and($stored)->not->toContain('Secret')
        ->and($stored)->not->toContain('new@example.com');

    expect(freshPost($pending)->status)->not->toBe(PostStatus::PendingApproval);
});

it('blocks billing, password, deletion and transfer, even in write mode', function () {
    $admin2 = memberOf($this->workspace, WorkspaceRole::Admin);

    impersonate($this->admin, $this->owner);

    $check = function () use ($admin2): void {
        $this->get('/billing')->assertForbidden();
        $this->post('/billing/checkout', ['plan' => 'agency', 'interval' => 'monthly'])->assertForbidden();
        $this->post('/billing/portal')->assertForbidden();
        $this->put('/settings/password', ['current_password' => 'password', 'password' => 'new-password-123', 'password_confirmation' => 'new-password-123'])->assertForbidden();
        $this->patch('/settings/profile', ['name' => 'X', 'email' => 'taken@example.com'])->assertForbidden();
        $this->delete('/settings/profile', ['password' => 'password', 'confirmation' => 'DELETE'])->assertForbidden();
        $this->delete('/workspace', ['password' => 'password', 'name' => $this->workspace->name])->assertForbidden();
        $this->post('/workspace/transfer', ['user_id' => $admin2->id, 'password' => 'password'])->assertForbidden();
        $this->post('/user/two-factor-authentication')->assertForbidden();
        $this->post('/settings/data-export')->assertForbidden();
    };

    $check();
    enableWriteMode();
    $check();

    expect($this->workspace->fresh())->not->toBeNull()
        ->and($this->workspace->fresh()->owner_id)->toBe($this->owner->id)
        ->and($this->owner->fresh()->email)->not->toBe('taken@example.com');
});

it('keeps the admin panel closed while impersonating', function () {
    impersonate($this->admin, $this->owner);

    $this->get('/admin')->assertNotFound();
    $this->get('/admin/users')->assertNotFound();
    $this->post(route('admin.users.impersonate', $this->owner), ['reason' => 'Nested'])->assertNotFound();
});

it('ends on its own after 30 minutes', function () {
    impersonate($this->admin, $this->owner);

    $this->travel(29)->minutes();
    $this->get('/dashboard')->assertOk();
    $this->assertAuthenticatedAs($this->owner);

    $this->travel(2)->minutes();
    $before = session()->getId();
    $this->get('/dashboard')->assertRedirect(route('admin.dashboard'));

    $this->assertAuthenticatedAs($this->admin);
    expect(session()->getId())->not->toBe($before)
        ->and(session()->has('impersonation'))->toBeFalse();

    $row = auditRows('user.impersonate.timeout')->sole();
    expect($row->admin_id)->toBe($this->admin->id)
        ->and($row->subject_id)->toBe($this->owner->id)
        ->and($row->reason)->toBe('Customer ticket #123');

    $this->get('/admin')->assertOk();
});

it('times out an Inertia visit with a full-page redirect', function () {
    impersonate($this->admin, $this->owner);
    $this->travel(31)->minutes();

    $this->get('/dashboard', ['X-Inertia' => 'true'])
        ->assertStatus(409)
        ->assertHeader('X-Inertia-Location', route('admin.dashboard'));
});

it('exits back to the admin, regenerating the session', function () {
    impersonate($this->admin, $this->owner);
    $before = session()->getId();

    $this->post(route('admin.impersonate.exit'))->assertRedirect(route('admin.dashboard'));

    $this->assertAuthenticatedAs($this->admin);
    expect(session()->getId())->not->toBe($before);
    expect(auditRows('user.impersonate.stop')->sole()->subject_id)->toBe($this->owner->id);

    $this->get('/admin')->assertOk()->assertInertia(fn (Assert $page) => $page->where('impersonation', null));
});

it('treats logout as leaving the impersonation', function () {
    impersonate($this->admin, $this->owner);

    $this->post('/logout')->assertRedirect(route('admin.dashboard'));

    $this->assertAuthenticatedAs($this->admin);
    expect(auditRows('user.impersonate.stop'))->toHaveCount(1);
});

it('answers 404 to the exit routes without an impersonation', function () {
    $this->actingAs($this->owner)->post(route('admin.impersonate.exit'))->assertNotFound();
    $this->actingAs($this->owner)->post(route('admin.impersonate.write-mode'), ['reason' => 'Trying it'])->assertNotFound();
});

it('refuses a suspended user', function () {
    $this->owner->forceFill(['suspended_at' => now()])->save();

    impersonate($this->admin, $this->owner)->assertForbidden();
});

it('does not touch another user that is not the target', function () {
    $other = User::factory()->create();

    impersonate($this->admin, $this->owner);

    expect(auditRows()->pluck('subject_id')->all())->not->toContain($other->id);
});
