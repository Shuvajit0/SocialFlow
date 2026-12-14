<?php

use App\Enums\ChannelStatus;
use App\Enums\SocialProvider;
use App\Models\Channel;
use App\Models\Workspace;
use App\Support\CurrentWorkspace;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Facades\DB;

beforeEach(function () {
    $this->workspace = Workspace::factory()->create();
    app(CurrentWorkspace::class)->set($this->workspace);
});

it('stores tokens encrypted at rest and decrypts them on the model', function () {
    $channel = Channel::factory()->create([
        'access_token' => 'plain-access-token',
        'refresh_token' => 'plain-refresh-token',
    ]);

    $raw = DB::table('channels')->where('id', $channel->id)->first();

    expect($raw->access_token)->not->toBe('plain-access-token')
        ->and($raw->access_token)->not->toContain('plain-access-token')
        ->and($raw->refresh_token)->not->toContain('plain-refresh-token')
        ->and(decrypt($raw->access_token, false))->toBe('plain-access-token');

    $fresh = $channel->fresh();

    expect($fresh->access_token)->toBe('plain-access-token')
        ->and($fresh->refresh_token)->toBe('plain-refresh-token');
});

it('never exposes tokens when serialized', function () {
    $channel = Channel::factory()->create();

    expect($channel->toArray())->not->toHaveKeys(['access_token', 'refresh_token'])
        ->and($channel->toJson())->not->toContain($channel->access_token);
});

it('casts provider and status to enums', function () {
    $channel = Channel::factory()->provider(SocialProvider::Instagram)->create()->fresh();

    expect($channel->provider)->toBe(SocialProvider::Instagram)
        ->and($channel->status)->toBe(ChannelStatus::Active)
        ->and($channel->provider->publishQueue())->toBe('publish-instagram')
        ->and($channel->workspace->is($this->workspace))->toBeTrue();
});

it('knows when its token is expired', function () {
    expect(Channel::factory()->expired()->create()->isTokenExpired())->toBeTrue()
        ->and(Channel::factory()->create(['token_expires_at' => now()->addMinutes(3)])->isTokenExpired(300))->toBeTrue()
        ->and(Channel::factory()->create()->isTokenExpired())->toBeFalse()
        ->and(Channel::factory()->create(['token_expires_at' => null])->isTokenExpired())->toBeFalse();
});

it('can be marked as needing a reconnect', function () {
    $channel = Channel::factory()->create();

    $channel->markNeedsReconnect();

    expect($channel->fresh()->status)->toBe(ChannelStatus::NeedsReconnect)
        ->and($channel->fresh()->isActive())->toBeFalse();
});

it('does not allow the same account twice in one workspace', function () {
    Channel::factory()->provider(SocialProvider::Facebook)->create(['external_id' => '123']);

    Channel::factory()->provider(SocialProvider::Facebook)->create(['external_id' => '123']);
})->throws(UniqueConstraintViolationException::class);

it('allows the same account in different workspaces', function () {
    $other = Workspace::factory()->create();
    $current = app(CurrentWorkspace::class);

    Channel::factory()->provider(SocialProvider::Facebook)->create(['external_id' => '123']);
    $current->runAs($other, fn () => Channel::factory()->provider(SocialProvider::Facebook)->create(['external_id' => '123']));

    expect(Channel::acrossWorkspaces()->where('external_id', '123')->count())->toBe(2);
});
