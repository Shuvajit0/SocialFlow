<?php

use App\Enums\PostStatus;
use App\Enums\PostTargetStatus;
use App\Enums\SocialProvider;
use App\Jobs\PublishToChannel;
use App\Models\Channel;
use App\Models\Post;
use App\Models\PostTarget;
use App\Models\Workspace;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Queue;

beforeEach(function () {
    $this->workspace = Workspace::factory()->create();
    $this->facebook = Channel::factory()->for($this->workspace)->provider(SocialProvider::Facebook)->create();
    $this->instagram = Channel::factory()->for($this->workspace)->provider(SocialProvider::Instagram)->create();
});

function duePost(Workspace $workspace, array $channels, ?callable $factory = null): Post
{
    $post = ($factory ? $factory(Post::factory()) : Post::factory()->due())->for($workspace)->create();

    foreach ($channels as $channel) {
        PostTarget::factory()->for($post)->for($channel)->create();
    }

    return $post;
}

it('publishes a due post to every channel', function () {
    $post = duePost($this->workspace, [$this->facebook, $this->instagram]);

    $this->artisan('posts:dispatch-due')->assertSuccessful();

    $targets = PostTarget::acrossWorkspaces()->where('post_id', $post->id)->with('channel')->get();

    expect($targets)->toHaveCount(2);

    foreach ($targets as $target) {
        $platform = Channel::acrossWorkspaces()->find($target->channel_id)->provider->value;

        expect($target->status)->toBe(PostTargetStatus::Published)
            ->and($target->external_post_id)->toStartWith("fake_{$platform}_")
            ->and($target->url)->toBe("https://fake.socialflow.test/{$platform}/posts/{$target->external_post_id}")
            ->and($target->published_at)->not->toBeNull()
            ->and($target->locked_at)->toBeNull()
            ->and($target->attempts)->toBe(1)
            ->and($target->error)->toBeNull();
    }

    expect(freshPost($post)->status)->toBe(PostStatus::Published)
        ->and(fakeState()->publishCount())->toBe(2);
});

it('queues each target on its provider queue', function () {
    Queue::fake();
    $post = duePost($this->workspace, [$this->facebook, $this->instagram]);

    $this->artisan('posts:dispatch-due')->assertSuccessful();

    $fb = PostTarget::acrossWorkspaces()->where('channel_id', $this->facebook->id)->first();
    $ig = PostTarget::acrossWorkspaces()->where('channel_id', $this->instagram->id)->first();

    Queue::assertPushedOn('publish-facebook', PublishToChannel::class, fn ($job) => $job->targetId === $fb->id);
    Queue::assertPushedOn('publish-instagram', PublishToChannel::class, fn ($job) => $job->targetId === $ig->id);

    expect(freshPost($post)->status)->toBe(PostStatus::Publishing)
        ->and($fb->status)->toBe(PostTargetStatus::Queued)
        ->and($ig->status)->toBe(PostTargetStatus::Queued);
});

it('leaves future and draft posts alone', function () {
    Queue::fake();
    $future = duePost($this->workspace, [$this->facebook], fn ($f) => $f->scheduled(now()->addMinutes(5)));
    $draft = duePost($this->workspace, [$this->facebook], fn ($f) => $f->state(['scheduled_at' => now()->subHour()]));

    $this->artisan('posts:dispatch-due')->assertSuccessful();

    Queue::assertNothingPushed();
    expect(freshPost($future)->status)->toBe(PostStatus::Scheduled)
        ->and(freshPost($draft)->status)->toBe(PostStatus::Draft);
});

it('dispatches each target only once when run twice', function () {
    Queue::fake();
    duePost($this->workspace, [$this->facebook, $this->instagram]);

    $this->artisan('posts:dispatch-due')->assertSuccessful();
    $this->artisan('posts:dispatch-due')->assertSuccessful();

    Queue::assertPushed(PublishToChannel::class, 2);
});

it('marks a due post without targets as failed', function () {
    Queue::fake();
    $post = Post::factory()->due()->for($this->workspace)->create();

    $this->artisan('posts:dispatch-due')->assertSuccessful();

    expect(freshPost($post)->status)->toBe(PostStatus::Failed);
    Queue::assertNothingPushed();
});

it('stores scheduled_at in UTC and dispatches at the right moment', function () {
    Queue::fake();

    $post = new Post(['content' => 'Launch day!', 'status' => PostStatus::Scheduled]);
    $post->workspace_id = $this->workspace->id;
    $post->scheduleFor('2026-12-20 09:00', 'Asia/Dhaka')->save();
    PostTarget::factory()->for($post)->for($this->facebook)->create();

    expect(DB::table('posts')->where('id', $post->id)->value('scheduled_at'))->toBe('2026-12-20 03:00:00')
        ->and(freshPost($post)->timezone)->toBe('Asia/Dhaka')
        ->and(freshPost($post)->scheduledAtLocal()->format('Y-m-d H:i'))->toBe('2026-12-20 09:00');

    $this->travelTo(Carbon::parse('2026-12-20 02:59:00', 'UTC'));
    $this->artisan('posts:dispatch-due')->assertSuccessful();
    Queue::assertNothingPushed();

    $this->travelTo(Carbon::parse('2026-12-20 03:00:00', 'UTC'));
    $this->artisan('posts:dispatch-due')->assertSuccessful();
    Queue::assertPushedOn('publish-facebook', PublishToChannel::class);
});

it('converts any timezone written to scheduled_at to UTC', function () {
    $post = Post::factory()->for($this->workspace)->create([
        'scheduled_at' => Carbon::parse('2026-12-20 09:00', 'Asia/Dhaka'),
    ]);

    expect(DB::table('posts')->where('id', $post->id)->value('scheduled_at'))->toBe('2026-12-20 03:00:00')
        ->and(freshPost($post)->scheduled_at->timezoneName)->toBe('UTC');
});
