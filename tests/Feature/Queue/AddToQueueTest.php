<?php

use App\Enums\PostStatus;
use App\Enums\SocialProvider;
use App\Models\Post;
use App\Models\PostTarget;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\Storage;

beforeEach(function () {
    Storage::fake(config('media.disk'));
    $this->travelTo(CarbonImmutable::parse('2027-01-04 00:00', 'UTC')); // Monday

    $this->user = User::factory()->withWorkspace()->create();
    $this->workspace = $this->user->currentWorkspace;
    $this->facebook = channelIn($this->workspace, SocialProvider::Facebook);
    $this->linkedin = channelIn($this->workspace, SocialProvider::LinkedIn);
});

function queuePayload(array $channels, array $overrides = []): array
{
    return postPayload($channels, ['action' => 'queue', 'scheduled_at' => null, ...$overrides]);
}

it('splits into one post per channel, each at its own next slot, linked by group_uuid', function () {
    slotFor($this->facebook, 1, '09:00', 'Asia/Dhaka'); // 03:00 UTC
    slotFor($this->linkedin, 2, '18:00', 'America/New_York'); // Tue 23:00 UTC

    $this->actingAs($this->user)
        ->post(route('posts.store'), queuePayload([$this->facebook, $this->linkedin], [
            'overrides' => [$this->linkedin->id => 'Longer LinkedIn text'],
        ]))
        ->assertSessionHasNoErrors()
        ->assertRedirect(route('posts.index', ['tab' => 'scheduled']));

    $posts = Post::acrossWorkspaces()->with('targets')->orderBy('id')->get();

    expect($posts)->toHaveCount(2)
        ->and($posts->pluck('group_uuid')->unique())->toHaveCount(1)
        ->and($posts[0]->group_uuid)->not->toBeNull()
        ->and($posts->pluck('status')->all())->toBe([PostStatus::Scheduled, PostStatus::Scheduled]);

    [$fb, $li] = $posts;
    expect($fb->targets->sole()->channel_id)->toBe($this->facebook->id)
        ->and($fb->scheduled_at->format('Y-m-d H:i'))->toBe('2027-01-04 03:00')
        ->and($fb->timezone)->toBe('Asia/Dhaka')
        ->and($fb->targets->sole()->override_content)->toBeNull()
        ->and($li->targets->sole()->channel_id)->toBe($this->linkedin->id)
        ->and($li->scheduled_at->format('Y-m-d H:i'))->toBe('2027-01-05 23:00')
        ->and($li->timezone)->toBe('America/New_York')
        ->and($li->targets->sole()->override_content)->toBe('Longer LinkedIn text');
});

it('never puts two posts in one slot on the same channel', function () {
    slotFor($this->facebook, 1, '09:00');
    slotFor($this->facebook, 1, '15:00');

    $this->actingAs($this->user)->post(route('posts.store'), queuePayload([$this->facebook]))->assertSessionHasNoErrors();
    $this->actingAs($this->user)->post(route('posts.store'), queuePayload([$this->facebook]))->assertSessionHasNoErrors();

    $times = Post::acrossWorkspaces()->orderBy('id')->get()->map(fn (Post $p) => $p->scheduled_at->format('Y-m-d H:i'))->all();

    expect($times)->toBe(['2027-01-04 09:00', '2027-01-04 15:00'])
        ->and(Post::acrossWorkspaces()->whereNotNull('group_uuid')->count())->toBe(0);
});

it('errors when a channel has no slots and creates nothing', function () {
    slotFor($this->facebook, 1, '09:00');

    $this->actingAs($this->user)
        ->post(route('posts.store'), queuePayload([$this->facebook, $this->linkedin]))
        ->assertSessionHasErrors('channel_ids');

    expect(Post::acrossWorkspaces()->count())->toBe(0);
});

it('rejects a channel from another workspace', function () {
    $other = User::factory()->withWorkspace()->create();
    $foreign = channelIn($other->currentWorkspace, SocialProvider::Facebook);
    slotFor($foreign, 1, '09:00');

    $this->actingAs($this->user)
        ->post(route('posts.store'), queuePayload([$foreign]))
        ->assertSessionHasErrors('channel_ids.0');

    expect(Post::acrossWorkspaces()->count())->toBe(0);
});

it('still runs the platform rules', function () {
    $x = channelIn($this->workspace, SocialProvider::X);
    slotFor($x, 1, '09:00');

    $this->actingAs($this->user)
        ->post(route('posts.store'), queuePayload([$x], ['content' => str_repeat('a', 300)]))
        ->assertSessionHasErrors("targets.{$x->id}.content");
});

it('queues an existing draft, keeping it for the first channel', function () {
    slotFor($this->facebook, 1, '09:00');
    slotFor($this->linkedin, 1, '10:00');
    $draft = postOn([$this->facebook], PostStatus::Draft, null, ['author_id' => $this->user->id]);

    $this->actingAs($this->user)
        ->put(route('posts.update', $draft), queuePayload([$this->facebook, $this->linkedin]))
        ->assertSessionHasNoErrors();

    $draft = freshPost($draft);
    expect($draft->status)->toBe(PostStatus::Scheduled)
        ->and($draft->scheduled_at->format('H:i'))->toBe('09:00')
        ->and(Post::acrossWorkspaces()->count())->toBe(2)
        ->and(PostTarget::acrossWorkspaces()->where('post_id', $draft->id)->pluck('channel_id')->all())->toBe([$this->facebook->id]);
});
