<?php

use App\Http\Middleware\SetCurrentWorkspace;
use App\Models\Media;
use App\Models\Post;
use App\Models\User;
use Illuminate\Auth\Middleware\Authenticate;
use Illuminate\Contracts\Auth\Middleware\AuthenticatesRequests;
use Illuminate\Contracts\Http\Kernel;
use Illuminate\Routing\Middleware\SubstituteBindings;
use Illuminate\Routing\Router;

it('runs auth, then SetCurrentWorkspace, then route model binding', function () {
    $priority = app(Kernel::class)->getMiddlewarePriority();

    $auth = array_search(AuthenticatesRequests::class, $priority, true);
    $workspace = array_search(SetCurrentWorkspace::class, $priority, true);
    $bindings = array_search(SubstituteBindings::class, $priority, true);

    expect($auth)->toBeInt()
        ->and($workspace)->toBeInt()
        ->and($bindings)->toBeInt()
        ->and($auth)->toBeLessThan($workspace)
        ->and($workspace)->toBeLessThan($bindings);

    // And the sorted middleware of a real workspace route follows it (the
    // router receives the priority list once the kernel handles a request).
    $this->get('/up');
    $router = app(Router::class);
    $sorted = $router->gatherRouteMiddleware($router->getRoutes()->getByName('posts.edit'));
    $position = fn (string $needle) => collect($sorted)->search(fn ($m) => is_string($m) && str_starts_with($m, $needle));

    expect($position(Authenticate::class))->toBeLessThan($position(SetCurrentWorkspace::class))
        ->and($position(SetCurrentWorkspace::class))->toBeLessThan($position(SubstituteBindings::class));
});

it('redirects guests on workspace routes with bound models to login, not an error', function () {
    $post = Post::factory()->create();
    $media = Media::factory()->create(['workspace_id' => $post->workspace_id]);

    $this->get(route('posts.edit', $post))->assertRedirect(route('login'));
    $this->put(route('posts.update', $post))->assertRedirect(route('login'));
    $this->delete(route('posts.media.destroy', [$post, $media]))->assertRedirect(route('login'));
    $this->get(route('posts.index'))->assertRedirect(route('login'));
});

it('404s a post from another workspace for a logged-in member', function () {
    $user = User::factory()->withWorkspace()->create();
    $foreign = Post::factory()->create();

    $this->actingAs($user)->get(route('posts.edit', $foreign))->assertNotFound();
});
