<?php

use App\Models\Post;
use App\Models\User;
use App\Services\Media\PostMediaAttacher;
use App\Support\CurrentWorkspace;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\ValidationException;

beforeEach(function () {
    Storage::fake(config('media.disk'));

    $this->owner = User::factory()->withWorkspace()->create();
    $this->workspace = $this->owner->currentWorkspace;
    $this->post = Post::factory()->create(['workspace_id' => $this->workspace->id]);

    $this->otherWorkspace = User::factory()->withWorkspace()->create()->currentWorkspace;
});

it('attaches own media to a post in order', function () {
    $a = storedMedia($this->workspace);
    $b = storedMedia($this->workspace);

    $this->actingAs($this->owner)
        ->post(route('posts.media.store', $this->post), ['media_ids' => [$b->id, $a->id]])
        ->assertRedirect()
        ->assertSessionHasNoErrors();

    expect(DB::table('media_post')->orderBy('order')->pluck('media_id')->all())->toBe([$b->id, $a->id]);
});

it('cannot attach media from another workspace', function () {
    $foreign = storedMedia($this->otherWorkspace);

    $this->actingAs($this->owner)
        ->post(route('posts.media.store', $this->post), ['media_ids' => [$foreign->id]])
        ->assertSessionHasErrors('media_ids');

    expect(DB::table('media_post')->count())->toBe(0);
});

it('attaches nothing when one of the media is foreign', function () {
    $own = storedMedia($this->workspace);
    $foreign = storedMedia($this->otherWorkspace);

    $this->actingAs($this->owner)
        ->post(route('posts.media.store', $this->post), ['media_ids' => [$own->id, $foreign->id]])
        ->assertSessionHasErrors('media_ids');

    expect(DB::table('media_post')->count())->toBe(0);
});

it('rejects foreign media at the service level too', function () {
    $foreign = storedMedia($this->otherWorkspace);

    app(CurrentWorkspace::class)->runAs(
        $this->workspace,
        fn () => app(PostMediaAttacher::class)->attach($this->post, [$foreign->id]),
    );
})->throws(ValidationException::class);

it('cannot attach to another workspace post', function () {
    $foreignPost = Post::factory()->create(['workspace_id' => $this->otherWorkspace->id]);
    $own = storedMedia($this->workspace);

    $this->actingAs($this->owner)
        ->post(route('posts.media.store', $foreignPost), ['media_ids' => [$own->id]])
        ->assertNotFound();

    expect(DB::table('media_post')->count())->toBe(0);
});

it('detaches media from a post', function () {
    $media = storedMedia($this->workspace);
    app(CurrentWorkspace::class)->runAs(
        $this->workspace,
        fn () => app(PostMediaAttacher::class)->attach($this->post, [$media->id]),
    );

    $this->actingAs($this->owner)
        ->delete(route('posts.media.destroy', [$this->post, $media]))
        ->assertRedirect();

    expect(DB::table('media_post')->count())->toBe(0);
});
