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

it('runs a metrics queue per platform under its own supervisor', function () {
    $queues = config('horizon.defaults.supervisor-metrics.queue');

    foreach (SocialProvider::cases() as $provider) {
        expect($queues)->toContain($provider->metricsQueue())
            ->and(config('horizon.defaults.supervisor-publish.queue'))->not->toContain($provider->metricsQueue());
    }

    expect(config('horizon.defaults.supervisor-metrics.connection'))->toBe('redis');
});

it('runs the reports queue under its own supervisor', function () {
    expect(config('horizon.defaults.supervisor-reports.queue'))->toBe([config('reports.queue')])
        ->and(config('horizon.defaults.supervisor-reports.timeout'))->toBeGreaterThan(config('reports.pdf.timeout'));
});
