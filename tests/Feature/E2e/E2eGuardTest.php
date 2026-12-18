<?php

use App\Models\User;
use App\Support\E2eGuard;
use Database\Seeders\E2eSeeder;

it('refuses to run the E2eSeeder outside APP_ENV=e2e', function () {
    app()->detectEnvironment(fn () => 'local');

    expect(fn () => $this->seed(E2eSeeder::class))->toThrow(RuntimeException::class, 'APP_ENV is [local]');
    expect(User::query()->where('email', E2eSeeder::EMAIL)->exists())->toBeFalse();
});

it('fails e2e:prepare in the testing environment without touching the database', function () {
    User::factory()->create();

    $this->artisan('e2e:prepare')->assertFailed();

    expect(User::query()->count())->toBe(1);
});

it('accepts only a sqlite file inside storage/e2e in the e2e environment', function (string $env, array $connection, ?string $expected) {
    $reason = E2eGuard::reason($env, $connection);

    $expected === null ? expect($reason)->toBeNull() : expect($reason)->toContain($expected);
})->with([
    'safe relative' => ['e2e', ['driver' => 'sqlite', 'database' => 'storage/e2e/e2e.sqlite'], null],
    'production' => ['production', ['driver' => 'sqlite', 'database' => 'storage/e2e/e2e.sqlite'], 'APP_ENV'],
    'local' => ['local', ['driver' => 'sqlite', 'database' => 'storage/e2e/e2e.sqlite'], 'APP_ENV'],
    'pgsql' => ['e2e', ['driver' => 'pgsql', 'database' => 'socialflow'], 'sqlite'],
    'memory' => ['e2e', ['driver' => 'sqlite', 'database' => ':memory:'], 'storage/e2e'],
    'default sqlite' => ['e2e', ['driver' => 'sqlite', 'database' => 'database/database.sqlite'], 'not inside'],
    'dot-dot escape' => ['e2e', ['driver' => 'sqlite', 'database' => 'storage/e2e/../../database/database.sqlite'], 'not inside'],
]);

it('accepts an absolute path inside storage/e2e', function () {
    expect(E2eGuard::reason('e2e', ['driver' => 'sqlite', 'database' => storage_path('e2e/e2e.sqlite')]))->toBeNull()
        ->and(E2eGuard::reason('e2e', ['driver' => 'sqlite', 'database' => storage_path('e2e/sub/e2e.sqlite')]))->not->toBeNull();
});

it('refuses e2e:verification-url outside the e2e environment', function () {
    $user = User::factory()->unverified()->create();

    $this->artisan('e2e:verification-url', ['email' => $user->email])
        ->expectsOutputToContain('Refusing to run e2e setup')
        ->assertFailed();
});
