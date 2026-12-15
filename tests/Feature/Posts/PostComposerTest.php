<?php

use App\Enums\MediaStatus;
use App\Enums\PostStatus;
use App\Enums\PostTargetStatus;
use App\Enums\SocialProvider;
use App\Models\Media;
use App\Models\Post;
use App\Models\PostTarget;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Inertia\Testing\AssertableInertia as Assert;

beforeEach(function () {
    Storage::fake(config('media.disk'));

    $this->user = User::factory()->withWorkspace()->create();
    $this->workspace = $this->user->currentWorkspace;
    $this->x = channelIn($this->workspace, SocialProvider::X);
    $this->facebook = channelIn($this->workspace, SocialProvider::Facebook);

    $this->other = User::factory()->withWorkspace()->create();
    $this->otherWorkspace = $this->other->currentWorkspace;
});

function soleTargets(): array
{
    return PostTarget::acrossWorkspaces()->orderBy('channel_id')->get()->keyBy('channel_id')->all();
}

/*
| Override content
*/

it('stores per-channel override content and uses it for that channel\'s limit', function () {
    $long = trim(str_repeat('Long Facebook text. ', 20)); // 399 chars, too long for X

    $this->actingAs($this->user)
        ->post(route('posts.store'), postPayload([$this->x, $this->facebook], [
            'content' => $long,
            'overrides' => [$this->x->id => 'Short for X', $this->facebook->id => '   '],
        ]))
        ->assertSessionHasNoErrors();

    $targets = soleTargets();
    expect($targets[$this->x->id]->override_content)->toBe('Short for X')
        ->and($targets[$this->x->id]->content())->toBe('Short for X')
        ->and($targets[$this->facebook->id]->override_content)->toBeNull()
        ->and($targets[$this->facebook->id]->content())->toBe($long);
});

it('validates the override, not the main text, for the overridden channel', function () {
    $this->actingAs($this->user)
        ->post(route('posts.store'), postPayload([$this->x], [
            'content' => 'Short',
            'overrides' => [$this->x->id => str_repeat('a', 300)],
        ]))
        ->assertSessionHasErrors("targets.{$this->x->id}.content");
});

it('stores no override when it equals the main text or belongs to an unselected channel', function () {
    $this->actingAs($this->user)
        ->post(route('posts.store'), postPayload([$this->facebook], [
            'content' => 'Same',
            'overrides' => [$this->facebook->id => 'Same', $this->x->id => 'Not selected'],
        ]))
        ->assertSessionHasNoErrors();

    expect(PostTarget::acrossWorkspaces()->sole()->override_content)->toBeNull()
        ->and(PostTarget::acrossWorkspaces()->count())->toBe(1);
});

/*
| Tenant isolation
*/

it('rejects a channel from another workspace', function (string $action) {
    $foreign = channelIn($this->otherWorkspace, SocialProvider::Facebook);

    $this->actingAs($this->user)
        ->post(route('posts.store'), postPayload([$this->facebook, $foreign], ['action' => $action]))
        ->assertSessionHasErrors('channel_ids.1');

    expect(Post::acrossWorkspaces()->count())->toBe(0)
        ->and(PostTarget::acrossWorkspaces()->count())->toBe(0);
})->with(['draft', 'schedule']);

it('rejects media from another workspace and trashed media', function () {
    $foreign = Media::factory()->create(['workspace_id' => $this->otherWorkspace->id]);
    $trashed = Media::factory()->create(['workspace_id' => $this->workspace->id]);
    $trashed->delete();

    $this->actingAs($this->user)
        ->post(route('posts.store'), postPayload([$this->facebook], ['action' => 'draft', 'media_ids' => [$foreign->id]]))
        ->assertSessionHasErrors('media_ids.0');

    $this->actingAs($this->user)
        ->post(route('posts.store'), postPayload([$this->facebook], ['media_ids' => [$trashed->id]]))
        ->assertSessionHasErrors('media_ids.0');

    expect(Post::acrossWorkspaces()->count())->toBe(0)
        ->and(DB::table('media_post')->count())->toBe(0);
});

it('404s editing or updating another workspace\'s post', function () {
    $foreignPost = Post::factory()->create(['workspace_id' => $this->otherWorkspace->id]);

    $this->actingAs($this->user)->get(route('posts.edit', $foreignPost))->assertNotFound();
    $this->actingAs($this->user)
        ->put(route('posts.update', $foreignPost), postPayload([$this->facebook]))
        ->assertNotFound();

    expect(freshPost($foreignPost)->content)->toBe($foreignPost->content);
});

/*
| Scheduling
*/

it('stores the schedule in UTC and keeps the user\'s timezone', function () {
    $this->travelTo('2026-12-14 12:00:00');

    $this->actingAs($this->user)
        ->post(route('posts.store'), postPayload([$this->facebook], [
            'scheduled_at' => '2026-12-20T10:00',
            'timezone' => 'Asia/Dhaka',
        ]))
        ->assertRedirect(route('posts.index', ['tab' => 'scheduled']))
        ->assertSessionHasNoErrors();

    $post = Post::query()->sole();
    expect($post->status)->toBe(PostStatus::Scheduled)
        ->and($post->timezone)->toBe('Asia/Dhaka')
        ->and($post->getRawOriginal('scheduled_at'))->toBe('2026-12-20 04:00:00')
        ->and($post->scheduledAtLocal()->format('Y-m-d H:i'))->toBe('2026-12-20 10:00')
        ->and($post->author_id)->toBe($this->user->id)
        ->and($post->targets()->pluck('status')->all())->toBe([PostTargetStatus::Pending]);
});

it('rejects a time in the past or a missing time when scheduling', function () {
    $this->travelTo('2026-12-14 12:00:00');

    // 17:30 in Dhaka is 11:30 UTC: already past.
    $this->actingAs($this->user)
        ->post(route('posts.store'), postPayload([$this->facebook], ['scheduled_at' => '2026-12-14T17:30', 'timezone' => 'Asia/Dhaka']))
        ->assertSessionHasErrors('scheduled_at');

    $this->actingAs($this->user)
        ->post(route('posts.store'), postPayload([$this->facebook], ['scheduled_at' => null]))
        ->assertSessionHasErrors('scheduled_at');

    $this->actingAs($this->user)
        ->post(route('posts.store'), postPayload([$this->facebook], ['timezone' => 'Mars/Olympus']))
        ->assertSessionHasErrors('timezone');
});

it('publishes now without waiting for the scheduler', function () {
    // phpunit.xml: QUEUE_CONNECTION=sync, SOCIAL_DRIVER=fake with no failures.
    $this->actingAs($this->user)
        ->post(route('posts.store'), postPayload([$this->x, $this->facebook], ['action' => 'publish_now', 'scheduled_at' => null]))
        ->assertRedirect(route('posts.index'))
        ->assertSessionHasNoErrors();

    $post = freshPost(Post::acrossWorkspaces()->sole());
    expect($post->status)->toBe(PostStatus::Published)
        ->and($post->scheduled_at->diffInSeconds(now(), true))->toBeLessThan(5)
        ->and(fakeState()->publishCalls)->toBe(2)
        ->and(PostTarget::acrossWorkspaces()->pluck('status')->unique()->all())->toBe([PostTargetStatus::Published]);
});

it('keeps a draft out of publishing', function () {
    $this->actingAs($this->user)
        ->post(route('posts.store'), postPayload([$this->facebook], ['action' => 'draft', 'scheduled_at' => now()->subDay()->format('Y-m-d\TH:i')]))
        ->assertSessionHasNoErrors();

    $post = Post::query()->sole();
    $this->artisan('posts:dispatch-due');

    expect(freshPost($post)->status)->toBe(PostStatus::Draft)
        ->and(fakeState()->publishCalls)->toBe(0);
});

/*
| Editing
*/

it('blocks editing once publishing has started', function (PostStatus $status) {
    $post = Post::factory()->create(['workspace_id' => $this->workspace->id, 'status' => $status, 'content' => 'Original']);

    $this->actingAs($this->user)
        ->put(route('posts.update', $post), postPayload([$this->facebook], ['content' => 'Changed']))
        ->assertSessionHasErrors('post');

    expect(freshPost($post)->content)->toBe('Original')
        ->and(freshPost($post)->status)->toBe($status);

    $this->actingAs($this->user)
        ->get(route('posts.edit', $post))
        ->assertInertia(fn (Assert $page) => $page->where('post.editable', false));
})->with([PostStatus::Publishing, PostStatus::Published, PostStatus::PartiallyPublished]);

it('resets the targets when a scheduled post is edited', function () {
    $post = Post::factory()->scheduled()->create(['workspace_id' => $this->workspace->id]);
    $old = PostTarget::factory()->for($post)->for($this->facebook)->create([
        'status' => PostTargetStatus::Pending, 'override_content' => 'Old override',
    ]);
    $old->forceFill(['attempts' => 2, 'error' => 'Old error'])->save();
    PostTarget::factory()->for($post)->for($this->x)->create();

    $this->actingAs($this->user)
        ->put(route('posts.update', $post), postPayload([$this->facebook], ['content' => 'Edited']))
        ->assertSessionHasNoErrors();

    $targets = PostTarget::acrossWorkspaces()->get();
    expect($targets)->toHaveCount(1)
        ->and($targets[0]->channel_id)->toBe($this->facebook->id)
        ->and($targets[0]->id)->not->toBe($old->id)
        ->and($targets[0]->status)->toBe(PostTargetStatus::Pending)
        ->and($targets[0]->attempts)->toBe(0)
        ->and($targets[0]->error)->toBeNull()
        ->and($targets[0]->override_content)->toBeNull()
        ->and(freshPost($post)->content)->toBe('Edited');
});

it('lets a scheduled post go back to draft', function () {
    $post = Post::factory()->scheduled()->create(['workspace_id' => $this->workspace->id]);

    $this->actingAs($this->user)
        ->put(route('posts.update', $post), postPayload([$this->facebook], ['action' => 'draft']))
        ->assertRedirect(route('posts.edit', $post));

    expect(freshPost($post)->status)->toBe(PostStatus::Draft);
});

/*
| Media
*/

it('stores media in the given order and clears expiry once scheduled', function () {
    $a = storedMedia($this->workspace);
    $b = storedMedia($this->workspace);

    $this->actingAs($this->user)
        ->post(route('posts.store'), postPayload([$this->facebook], ['action' => 'draft', 'media_ids' => [$b->id, $a->id]]))
        ->assertSessionHasNoErrors();

    $post = Post::query()->sole();
    expect($post->media->pluck('id')->all())->toBe([$b->id, $a->id])
        ->and(freshMedia($a)->expires_at)->not->toBeNull();

    $this->actingAs($this->user)
        ->put(route('posts.update', $post), postPayload([$this->facebook], ['media_ids' => [$a->id, $b->id]]))
        ->assertSessionHasNoErrors();

    expect($post->fresh()->media->pluck('id')->all())->toBe([$a->id, $b->id])
        ->and(freshMedia($a)->expires_at)->toBeNull()
        ->and(freshMedia($b)->expires_at)->toBeNull();

    // Removing media from the scheduled post gives it an expiry again.
    $this->actingAs($this->user)
        ->put(route('posts.update', $post), postPayload([$this->facebook], ['media_ids' => [$a->id]]))
        ->assertSessionHasNoErrors();

    expect(freshMedia($b)->expires_at)->not->toBeNull()
        ->and(freshMedia($a)->expires_at)->toBeNull();
});

it('shows removed media on a draft and drops it on the next save', function () {
    $kept = storedMedia($this->workspace);
    $removed = storedMedia($this->workspace);
    $post = Post::factory()->create(['workspace_id' => $this->workspace->id]);
    PostTarget::factory()->for($post)->for($this->facebook)->create();
    DB::table('media_post')->insert([
        ['post_id' => $post->id, 'media_id' => $kept->id, 'order' => 1],
        ['post_id' => $post->id, 'media_id' => $removed->id, 'order' => 2],
    ]);
    $removed->delete();

    $this->actingAs($this->user)
        ->get(route('posts.edit', $post))
        ->assertInertia(fn (Assert $page) => $page
            ->component('posts/composer')
            ->where('post.media.0.id', $kept->id)
            ->where('post.media.0.removed', false)
            ->where('post.media.0.expires_at', fn ($v) => $v !== null)
            ->where('post.media.1.id', $removed->id)
            ->where('post.media.1.removed', true));

    $this->actingAs($this->user)
        ->put(route('posts.update', $post), postPayload([$this->facebook], ['action' => 'draft', 'media_ids' => [$kept->id]]))
        ->assertSessionHasNoErrors();

    expect(DB::table('media_post')->where('post_id', $post->id)->pluck('media_id')->all())->toBe([$kept->id]);
});

it('never publishes a post whose media was removed', function () {
    $media = Media::factory()->create(['workspace_id' => $this->workspace->id, 'status' => MediaStatus::Ready]);
    $post = Post::factory()->due()->create(['workspace_id' => $this->workspace->id]);
    PostTarget::factory()->for($post)->for($this->facebook)->create(['status' => PostTargetStatus::Pending]);
    DB::table('media_post')->insert(['post_id' => $post->id, 'media_id' => $media->id, 'order' => 1]);
    $media->delete();

    $this->artisan('posts:dispatch-due');

    $target = PostTarget::acrossWorkspaces()->sole();
    expect($target->status)->toBe(PostTargetStatus::Failed)
        ->and($target->error)->toBe('Media removed')
        ->and(fakeState()->publishCalls)->toBe(0)
        ->and(freshPost($post)->status)->toBe(PostStatus::Failed);
});

/*
| Calendar prefill
*/

it('prefills the composer from the calendar query', function () {
    $this->actingAs($this->user)
        ->get(route('posts.create', ['scheduled_at' => '2027-03-10T14:30', 'timezone' => 'Asia/Dhaka']))
        ->assertInertia(fn (Assert $page) => $page
            ->where('prefill.scheduled_at', '2027-03-10T14:30')
            ->where('prefill.timezone', 'Asia/Dhaka'));
});

it('ignores a malformed prefill', function (array $query) {
    $this->actingAs($this->user)
        ->get(route('posts.create', $query))
        ->assertInertia(fn (Assert $page) => $page->where('prefill', null));
})->with([
    [['scheduled_at' => 'tomorrow']],
    [['scheduled_at' => '2027-13-45T99:99']],
    [[]],
]);
