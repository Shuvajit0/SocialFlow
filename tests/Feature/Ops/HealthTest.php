<?php

use Illuminate\Support\Facades\Redis;

function fakeRedisPing(bool $ok = true): void
{
    $connection = Mockery::mock();
    $ok
        ? $connection->shouldReceive('ping')->andReturn(true)
        : $connection->shouldReceive('ping')->andThrow(new RuntimeException('Connection refused 10.0.0.9:6379 password=hunter2'));

    Redis::shouldReceive('connection')->andReturn($connection);
}

it('reports ok when the database and redis answer', function () {
    fakeRedisPing();

    $this->getJson('/up')
        ->assertOk()
        ->assertExactJson(['status' => 'ok', 'checks' => ['database' => 'ok', 'redis' => 'ok']])
        ->assertHeader('Cache-Control', 'no-store, private');
});

it('returns 503 without any detail when redis is down', function () {
    fakeRedisPing(false);

    $response = $this->getJson('/up')->assertStatus(503)
        ->assertExactJson(['status' => 'fail', 'checks' => ['database' => 'ok', 'redis' => 'fail']]);

    expect($response->getContent())->not->toContain('10.0.0.9')->not->toContain('hunter2')->not->toContain('Connection');
});

it('returns 503 when the database is down', function () {
    fakeRedisPing();
    $default = config('database.default');
    config(['database.connections.broken' => ['driver' => 'sqlite', 'database' => '/nonexistent/dir/db.sqlite', 'prefix' => '']]);
    config(['database.default' => 'broken']);

    try {
        $this->getJson('/up')->assertStatus(503)
            ->assertJsonPath('checks.database', 'fail');
    } finally {
        config(['database.default' => $default]);
    }
});

it('sets no session cookie', function () {
    fakeRedisPing();

    $response = $this->get('/up');

    expect($response->headers->getCookies())->toBeEmpty();
});
