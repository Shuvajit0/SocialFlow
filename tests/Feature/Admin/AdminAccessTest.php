<?php

use App\Models\User;
use Illuminate\Support\Facades\Route;
use Inertia\Testing\AssertableInertia as Assert;

/**
 * Every /admin route except the impersonation exits (which need an active
 * impersonation), with a placeholder for each parameter.
 *
 * @return array<int, array{0: string, 1: string}>
 */
function adminRoutes(): array
{
    return collect(Route::getRoutes()->getRoutes())
        ->filter(fn ($route) => str_starts_with((string) $route->getName(), 'admin.') && ! str_starts_with((string) $route->getName(), 'admin.impersonate.'))
        ->map(fn ($route) => [
            collect($route->methods())->reject(fn ($m) => $m === 'HEAD')->first(),
            '/'.preg_replace('/\{[^}]+\}/', '1', $route->uri()),
        ])
        ->values()
        ->all();
}

it('answers 404 on every admin route to guests and to normal users', function () {
    $routes = adminRoutes();
    expect(count($routes))->toBeGreaterThan(15);

    $user = User::factory()->withTwoFactor()->create();

    foreach ($routes as [$method, $uri]) {
        $this->call($method, $uri, ['reason' => 'Looking around'])->assertNotFound();
    }

    foreach ($routes as [$method, $uri]) {
        $this->actingAs($user)->call($method, $uri, ['reason' => 'Looking around'])->assertNotFound();
    }
});

it('does not let workspace owners in', function () {
    [, $owner] = teamWorkspace('agency');

    $this->actingAs($owner)->get('/admin')->assertNotFound();
});

it('blocks a listed admin without two-factor authentication', function () {
    $admin = superAdmin(twoFactor: false);

    $this->actingAs($admin)->get('/admin')->assertNotFound();
    $this->actingAs($admin)->get('/admin/users')->assertNotFound();
});

it('blocks a listed admin whose email is not verified', function () {
    $admin = superAdmin(['email_verified_at' => null]);

    $this->actingAs($admin)->get('/admin')->assertNotFound();
});

it('matches the email list case-insensitively', function () {
    $admin = User::factory()->withTwoFactor()->create(['email' => 'Ops@SocialFlow.test']);
    config(['admin.emails' => ['ops@socialflow.test']]);

    $this->actingAs($admin)->get('/admin')->assertOk();
});

it('lets a super admin with 2FA in', function () {
    $admin = superAdmin();

    $this->actingAs($admin)->get('/admin')
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page->component('admin/dashboard')->has('stats.workspaces.byPlan'));
});

it('honours the IP allowlist', function () {
    $admin = superAdmin();
    config(['admin.ip_allowlist' => ['10.0.0.0/8', '192.168.1.7']]);

    $this->actingAs($admin)->get('/admin')->assertNotFound();
    $this->actingAs($admin)->withServerVariables(['REMOTE_ADDR' => '10.20.30.40'])->get('/admin')->assertOk();
    $this->actingAs($admin)->withServerVariables(['REMOTE_ADDR' => '192.168.1.7'])->get('/admin')->assertOk();
});

it('reads SUPER_ADMIN_EMAILS and ADMIN_IP_ALLOWLIST from the environment', function () {
    // env() reads $_SERVER / $_ENV before getenv(), and a copied .env.example
    // puts empty values there, so set (and afterwards restore) all three.
    $values = [
        'SUPER_ADMIN_EMAILS' => ' A@x.test ,b@x.test,',
        'ADMIN_IP_ALLOWLIST' => '10.0.0.0/8, 127.0.0.1',
    ];
    $saved = [];

    foreach ($values as $key => $value) {
        $saved[$key] = [$_SERVER[$key] ?? null, $_ENV[$key] ?? null, getenv($key)];
        $_SERVER[$key] = $_ENV[$key] = $value;
        putenv("{$key}={$value}");
    }

    try {
        $config = require config_path('admin.php');
    } finally {
        foreach ($saved as $key => [$server, $env, $process]) {
            if ($server === null) {
                unset($_SERVER[$key]);
            } else {
                $_SERVER[$key] = $server;
            }

            if ($env === null) {
                unset($_ENV[$key]);
            } else {
                $_ENV[$key] = $env;
            }

            putenv($process === false ? $key : "{$key}={$process}");
        }
    }

    expect($config['emails'])->toBe(['a@x.test', 'b@x.test'])
        ->and($config['ip_allowlist'])->toBe(['10.0.0.0/8', '127.0.0.1']);
});

it('records the last login, but not a super admin switching in', function () {
    $user = User::factory()->create(['password' => 'password']);

    $this->post('/login', ['email' => $user->email, 'password' => 'password'])->assertRedirect();
    $fresh = $user->fresh();
    expect($fresh->last_login_at)->not->toBeNull()
        ->and($fresh->last_login_ip)->toBe('127.0.0.1');

    $this->travel(2)->hours();
    $before = $fresh->last_login_at->toIso8601String();
    impersonate(superAdmin(), $fresh)->assertRedirect();

    expect($user->fresh()->last_login_at->toIso8601String())->toBe($before);
});
