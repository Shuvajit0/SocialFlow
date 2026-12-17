<?php

use App\Enums\SocialProvider;
use App\Jobs\BuildDataExport;
use App\Jobs\DeleteStoredFiles;
use App\Jobs\GenerateReportPdf;
use App\Jobs\ProcessMedia;
use App\Jobs\RunAgent;
use App\Jobs\SendScheduledReport;
use App\Jobs\StoreChannelAvatar;

it('runs the MVP platform publish queues under Horizon', function () {
    $queues = config('horizon.defaults.supervisor-publish.queue');

    foreach ([SocialProvider::Facebook, SocialProvider::Instagram, SocialProvider::LinkedIn] as $provider) {
        expect($queues)->toContain($provider->publishQueue());
    }

    expect(config('horizon.defaults.supervisor-default.queue'))->toBe(['default'])
        ->and(config('horizon.defaults.supervisor-media.queue'))->toBe([config('media.queue')])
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

it('gives every supervisor a retry_after longer than its timeout', function () {
    foreach (config('horizon.defaults') as $name => $supervisor) {
        $connection = config('queue.connections.'.$supervisor['connection']);

        expect($connection)->not->toBeNull("{$name} uses an unknown connection")
            ->and($connection['driver'])->toBe('redis')
            ->and($connection['retry_after'])->toBeGreaterThan($supervisor['timeout'], "{$name}: retry_after must exceed the timeout");
    }
});

it('runs long jobs on the redis-long connection when redis is the default', function () {
    config(['queue.default' => 'redis']);

    $jobs = [
        new RunAgent(1),
        new GenerateReportPdf(1),
        new SendScheduledReport(1),
        new ProcessMedia(1),
        new StoreChannelAvatar(1),
        new DeleteStoredFiles([]),
        new BuildDataExport(1),
    ];

    foreach ($jobs as $job) {
        $retryAfter = config('queue.connections.'.$job->connection.'.retry_after');

        expect($job->connection)->toBe('redis-long')
            ->and($retryAfter)->toBeGreaterThan($job->timeout ?? 0);
    }

    // Each long queue is served by a supervisor on that connection.
    $served = collect(config('horizon.defaults'))
        ->filter(fn (array $s) => $s['connection'] === 'redis-long')
        ->flatMap(fn (array $s) => $s['queue'])
        ->all();

    foreach ($jobs as $job) {
        expect($served)->toContain($job->queue);
    }
});

it('keeps long jobs on the default connection in tests (sync)', function () {
    expect((new RunAgent(1))->connection)->toBeNull();
});
