<?php

use Illuminate\Support\Facades\Redis;

function stagingPassword(): void
{
    config(['security.basic_auth.user' => 'team', 'security.basic_auth.password' => 's3cret-pass']);
}

it('adds noindex on staging', function () {
    config(['security.noindex' => true]);

    $response = $this->get('/');

    $response->assertHeader('X-Robots-Tag', 'noindex, nofollow');
    expect($response->getContent())->toContain('<meta name="robots" content="noindex, nofollow">');
});

it('stays indexable without the flag', function () {
    config(['security.noindex' => false]);

    $response = $this->get('/');

    expect($response->headers->has('X-Robots-Tag'))->toBeFalse()
        ->and($response->getContent())->not->toContain('noindex');
});

it('asks for the staging password when one is set', function () {
    stagingPassword();

    $this->get('/')->assertStatus(401)->assertHeader('WWW-Authenticate', 'Basic realm="Staging", charset="UTF-8"');

    $this->withHeader('Authorization', 'Basic '.base64_encode('team:wrong'))->get('/')->assertStatus(401);
    $this->withHeader('Authorization', 'Basic '.base64_encode('other:s3cret-pass'))->get('/')->assertStatus(401);
    $this->withHeader('Authorization', 'Basic '.base64_encode('team:s3cret-pass'))->get('/')->assertOk();
});

it('keeps machine endpoints out of basic auth', function () {
    stagingPassword();

    $connection = Mockery::mock();
    $connection->shouldReceive('ping')->andReturn(true);
    Redis::shouldReceive('connection')->andReturn($connection);

    $this->get('/up')->assertOk();
    // Signature checks still apply (400), but not the password (401).
    $this->post('/stripe/webhook')->assertStatus(400);
    $this->post('/meta/data-deletion')->assertStatus(400);
});

it('is off without a password', function () {
    config(['security.basic_auth.user' => 'team', 'security.basic_auth.password' => null]);

    $this->get('/')->assertOk();
});
