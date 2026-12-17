<?php

use App\Enums\PostStatus;
use App\Enums\PostTargetStatus;
use App\Enums\SocialProvider;
use App\Models\PostTarget;

beforeEach(function () {
    $this->admin = superAdmin();
    [$this->workspace, $this->owner] = teamWorkspace('pro');
    $this->channel = channelIn($this->workspace, SocialProvider::Facebook, [
        'access_token' => 'tok-very-secret-123',
        'refresh_token' => 'refresh-very-secret-456',
    ]);
    $this->post = postOn([$this->channel], PostStatus::Failed, now()->subHour(), ['content' => 'Unreleased product launch copy']);
    PostTarget::acrossWorkspaces()->where('post_id', $this->post->id)->update([
        'status' => PostTargetStatus::Failed->value,
        'error' => 'Rate limited by the platform',
        'override_content' => 'Facebook-only teaser text',
    ]);
});

it('never shows channel tokens or post content on the workspace page', function () {
    $raw = $this->channel->getRawOriginal('access_token');

    $response = $this->actingAs($this->admin)->get(route('admin.workspaces.show', $this->workspace))->assertOk();
    $body = $response->getContent();

    expect($body)->not->toContain('tok-very-secret-123')
        ->and($body)->not->toContain('refresh-very-secret-456')
        ->and($body)->not->toContain((string) $raw)
        ->and($body)->not->toContain('Unreleased product launch copy')
        ->and($body)->not->toContain('Facebook-only teaser text')
        ->and($body)->toContain('Rate limited by the platform');

    $response->assertInertia(fn ($page) => $page
        ->where('channels.0.name', $this->channel->name)
        ->missing('channels.0.access_token')
        ->where('failedTargets.0.post_id', $this->post->id));
});

it('never shows tokens on the other admin pages', function () {
    foreach (['/admin', '/admin/users', '/admin/workspaces', route('admin.users.show', $this->owner), '/admin/audit-log'] as $url) {
        $body = $this->actingAs($this->admin)->get($url)->assertOk()->getContent();

        expect($body)->not->toContain('tok-very-secret-123')
            ->and($body)->not->toContain('refresh-very-secret-456');
    }
});

it('shows post content only through the audited endpoint', function () {
    $this->actingAs($this->admin)->postJson(route('admin.posts.content', $this->post->id), [])->assertStatus(422);
    expect(auditRows())->toHaveCount(0);

    $this->actingAs($this->admin)->postJson(route('admin.posts.content', $this->post->id), ['reason' => 'Customer says the text was cut'])
        ->assertOk()
        ->assertJson([
            'content' => 'Unreleased product launch copy',
            'overrides' => [['channel' => $this->channel->name, 'content' => 'Facebook-only teaser text']],
        ]);

    $row = auditRows('post.view_content')->sole();
    expect($row->subject_type)->toBe('post')
        ->and($row->subject_id)->toBe($this->post->id)
        ->and($row->reason)->toBe('Customer says the text was cut')
        ->and($row->metadata)->toBe(['workspace_id' => $this->workspace->id])
        ->and(json_encode($row->getAttributes()))->not->toContain('Unreleased');
});

it('answers 404 for a post that does not exist', function () {
    $this->actingAs($this->admin)->postJson(route('admin.posts.content', 999999), ['reason' => 'Looking it up'])->assertNotFound();
});
