<?php

use App\Enums\MediaStatus;
use App\Enums\SocialProvider;
use App\Enums\WorkspaceRole;
use App\Models\Media;
use App\Models\Post;
use App\Models\User;
use App\Services\Social\Text\XTextLength;

beforeEach(function () {
    $this->user = User::factory()->withWorkspace()->create();
    $this->workspace = $this->user->currentWorkspace;
    $this->x = channelIn($this->workspace, SocialProvider::X);
    $this->instagram = channelIn($this->workspace, SocialProvider::Instagram);
    $this->facebook = channelIn($this->workspace, SocialProvider::Facebook);
});

it('rejects text over the X limit when scheduling', function () {
    $this->actingAs($this->user)
        ->post(route('posts.store'), postPayload([$this->x], ['content' => str_repeat('a', 281)]))
        ->assertSessionHasErrors("targets.{$this->x->id}.content");

    expect(Post::query()->count())->toBe(0);
});

it('accepts exactly 280 ASCII characters on X', function () {
    $this->actingAs($this->user)
        ->post(route('posts.store'), postPayload([$this->x], ['content' => str_repeat('a', 280)]))
        ->assertSessionHasNoErrors();

    expect(Post::query()->count())->toBe(1);
});

it('saves an over-limit post as a draft (platform rules only apply when scheduling)', function () {
    $this->actingAs($this->user)
        ->post(route('posts.store'), postPayload([$this->x, $this->instagram], [
            'action' => 'draft',
            'content' => str_repeat('a', 400),
        ]))
        ->assertSessionHasNoErrors();

    expect(Post::query()->sole()->status->value)->toBe('draft');
});

it('counts X text with twitter-text weights', function () {
    // CJK counts 2 per character: 150 characters weigh 300.
    $this->actingAs($this->user)
        ->post(route('posts.store'), postPayload([$this->x], ['content' => str_repeat('日', 150)]))
        ->assertSessionHasErrors("targets.{$this->x->id}.content");

    // A URL always counts 23, however long it is.
    $url = 'https://example.com/'.str_repeat('long-path/', 40);
    expect(XTextLength::weightedLength($url))->toBe(23);

    $this->actingAs($this->user)
        ->post(route('posts.store'), postPayload([$this->x], ['content' => str_repeat('a', 250).' '.$url]))
        ->assertSessionHasNoErrors();
});

it('counts Bangla like twitter-text does (weight 1, inside U+0000–U+10FF)', function () {
    expect(XTextLength::weightedLength(str_repeat('ক', 150)))->toBe(150);

    $this->actingAs($this->user)
        ->post(route('posts.store'), postPayload([$this->x], ['content' => str_repeat('ক', 281)]))
        ->assertSessionHasErrors("targets.{$this->x->id}.content");
});

it('matches the twitter-text fixture', function (string $text, int $weighted) {
    expect(XTextLength::weightedLength($text))->toBe($weighted);
})->with(function () {
    $cases = json_decode(file_get_contents(__DIR__.'/../../Fixtures/x-text-length.json'), true);

    foreach ($cases as $case) {
        yield $case['name'] => [$case['text'], $case['weighted']];
    }
});

it('counts other platforms in code points', function () {
    // 2,200 Bangla characters fit Instagram's 2,200 limit exactly.
    $media = Media::factory()->create(['workspace_id' => $this->workspace->id]);

    $this->actingAs($this->user)
        ->post(route('posts.store'), postPayload([$this->instagram], [
            'content' => str_repeat('ক', 2200),
            'media_ids' => [$media->id],
        ]))
        ->assertSessionHasNoErrors();
});

it('requires media on Instagram', function () {
    $this->actingAs($this->user)
        ->post(route('posts.store'), postPayload([$this->instagram, $this->facebook]))
        ->assertSessionHasErrors("targets.{$this->instagram->id}.media")
        ->assertSessionDoesntHaveErrors("targets.{$this->facebook->id}.media");

    $media = Media::factory()->create(['workspace_id' => $this->workspace->id]);

    $this->actingAs($this->user)
        ->post(route('posts.store'), postPayload([$this->instagram, $this->facebook], ['media_ids' => [$media->id]]))
        ->assertSessionHasNoErrors();
});

it('rejects a video that is too long or too large for the platform', function () {
    $long = Media::factory()->video()->create(['workspace_id' => $this->workspace->id, 'duration' => 200.0]);
    $big = Media::factory()->video()->create(['workspace_id' => $this->workspace->id, 'duration' => 30.0, 'size' => 600 * 1024 * 1024]);
    $ok = Media::factory()->video()->create(['workspace_id' => $this->workspace->id, 'duration' => 60.0, 'size' => 50 * 1024 * 1024]);

    $this->actingAs($this->user)
        ->post(route('posts.store'), postPayload([$this->x], ['media_ids' => [$long->id]]))
        ->assertSessionHasErrors(["targets.{$this->x->id}.media" => 'X: '.$long->original_name.' is 200s long; X allows 140s.']);

    $this->actingAs($this->user)
        ->post(route('posts.store'), postPayload([$this->x], ['media_ids' => [$big->id]]))
        ->assertSessionHasErrors("targets.{$this->x->id}.media");

    // Facebook allows the long video.
    $this->actingAs($this->user)
        ->post(route('posts.store'), postPayload([$this->facebook], ['media_ids' => [$long->id]]))
        ->assertSessionHasNoErrors();

    $this->actingAs($this->user)
        ->post(route('posts.store'), postPayload([$this->x], ['media_ids' => [$ok->id]]))
        ->assertSessionHasNoErrors();
});

it('rejects too many media and mixed media where the platform does not allow it', function () {
    $images = Media::factory()->count(5)->create(['workspace_id' => $this->workspace->id]);
    $video = Media::factory()->video()->create(['workspace_id' => $this->workspace->id, 'duration' => 10.0]);

    $this->actingAs($this->user)
        ->post(route('posts.store'), postPayload([$this->x], ['media_ids' => $images->pluck('id')->all()]))
        ->assertSessionHasErrors(["targets.{$this->x->id}.media" => 'X allows at most 4 media items.']);

    $this->actingAs($this->user)
        ->post(route('posts.store'), postPayload([$this->x], ['media_ids' => [$images[0]->id, $video->id]]))
        ->assertSessionHasErrors(["targets.{$this->x->id}.media" => 'X does not allow images and videos in one post.']);
});

it('rejects channels that need a reconnect and media that failed processing', function () {
    $broken = channelIn($this->workspace, SocialProvider::LinkedIn, ['status' => 'needs_reconnect']);
    $failed = Media::factory()->create(['workspace_id' => $this->workspace->id, 'status' => MediaStatus::Failed]);

    $this->actingAs($this->user)
        ->post(route('posts.store'), postPayload([$broken], ['media_ids' => [$failed->id]]))
        ->assertSessionHasErrors(['channel_ids', 'media_ids']);
});

it('requires content or media, and at least one channel', function () {
    $this->actingAs($this->user)
        ->post(route('posts.store'), postPayload([$this->facebook], ['content' => '   ']))
        ->assertSessionHasErrors("targets.{$this->facebook->id}.content");

    $this->actingAs($this->user)
        ->post(route('posts.store'), postPayload([], []))
        ->assertSessionHasErrors('channel_ids');
});

it('forbids members without an editing role from saving posts', function () {
    $viewer = User::factory()->create();
    $this->workspace->addMember($viewer, WorkspaceRole::Approver);
    $viewer->switchWorkspace($this->workspace);

    $this->actingAs($viewer)
        ->post(route('posts.store'), postPayload([$this->facebook]))
        ->assertForbidden();
});
