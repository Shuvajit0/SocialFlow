<?php

use App\Support\EnvFileKey;

beforeEach(function () {
    $this->envFile = tempnam(sys_get_temp_dir(), 'env-e2e-');
});

afterEach(function () {
    @unlink($this->envFile);
});

it('fills an empty APP_KEY line', function () {
    file_put_contents($this->envFile, "APP_NAME=SocialFlow\nAPP_KEY=\nAPP_DEBUG=true\n");

    $key = EnvFileKey::ensure($this->envFile);

    expect($key)->toStartWith('base64:')
        ->and(strlen(base64_decode(substr($key, 7))))->toBe(32)
        ->and(file_get_contents($this->envFile))->toBe("APP_NAME=SocialFlow\nAPP_KEY={$key}\nAPP_DEBUG=true\n");
});

it('appends APP_KEY when the line is missing', function () {
    file_put_contents($this->envFile, "APP_NAME=SocialFlow\n");

    $key = EnvFileKey::ensure($this->envFile);

    expect(file_get_contents($this->envFile))->toBe("APP_NAME=SocialFlow\nAPP_KEY={$key}\n");
});

it('leaves an existing key alone', function () {
    $contents = "APP_KEY=base64:qdgDCcpu3LKap07XkkyhP1kj1FvasMy0aZmX3xJ2lzE=\n";
    file_put_contents($this->envFile, $contents);

    expect(EnvFileKey::ensure($this->envFile))->toBe('base64:qdgDCcpu3LKap07XkkyhP1kj1FvasMy0aZmX3xJ2lzE=')
        ->and(file_get_contents($this->envFile))->toBe($contents);
});

it('ships .env.e2e.example without a key', function () {
    expect(file_get_contents(base_path('.env.e2e.example')))->toMatch('/^APP_KEY=$/m');
});
