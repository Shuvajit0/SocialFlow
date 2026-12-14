<?php

use App\Enums\SocialProvider;

it('runs the MVP platform publish queues under Horizon', function () {
    $queues = config('horizon.defaults.supervisor-publish.queue');

    foreach ([SocialProvider::Facebook, SocialProvider::Instagram, SocialProvider::LinkedIn] as $provider) {
        expect($queues)->toContain($provider->publishQueue());
    }

    expect(config('horizon.defaults.supervisor-default.queue'))->toBe(['default', 'media'])
        ->and(config('horizon.defaults.supervisor-publish.connection'))->toBe('redis');
});
