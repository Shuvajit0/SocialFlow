<?php

use App\Services\Media\VideoProbe;
use App\Support\Doctor\CheckResult;
use App\Support\Doctor\Doctor;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Redis;
use Illuminate\Support\Facades\Storage;
use Laravel\Horizon\Contracts\MasterSupervisorRepository;

function doctor(): Doctor
{
    return app(Doctor::class);
}

beforeEach(function () {
    Storage::fake('local');
    config(['media.disk' => 'local']);
});

it('passes the database and storage round trip', function () {
    expect(doctor()->database()->status)->toBe(CheckResult::PASS)
        ->and(doctor()->storage()->status)->toBe(CheckResult::PASS);

    // The probe file is cleaned up.
    expect(Storage::disk('local')->allFiles('doctor'))->toBe([]);
});

it('fails storage when the disk cannot be written', function () {
    config(['media.disk' => 'r2', 'filesystems.disks.r2.endpoint' => 'http://127.0.0.1:9', 'filesystems.disks.r2.bucket' => 'x', 'filesystems.disks.r2.key' => 'k', 'filesystems.disks.r2.secret' => 's']);

    $result = doctor()->storage();

    expect($result->status)->toBe(CheckResult::FAIL)
        ->and($result->message)->not->toContain('127.0.0.1');
});

it('fails APP_DEBUG and http APP_URL on production, only warns locally', function () {
    config(['app.debug' => true, 'app.url' => 'http://example.test']);

    expect(doctor()->debug()->status)->toBe(CheckResult::WARN)
        ->and(doctor()->https()->status)->toBe(CheckResult::WARN);

    app()->detectEnvironment(fn () => 'production');

    expect(doctor()->debug()->status)->toBe(CheckResult::FAIL)
        ->and(doctor()->https()->status)->toBe(CheckResult::FAIL);

    config(['app.debug' => false, 'app.url' => 'https://app.example.com']);

    expect(doctor()->debug()->status)->toBe(CheckResult::PASS)
        ->and(doctor()->https()->status)->toBe(CheckResult::PASS);
});

it('checks the mail configuration', function () {
    app()->detectEnvironment(fn () => 'staging');

    config(['mail.default' => 'log']);
    expect(doctor()->mail()->status)->toBe(CheckResult::FAIL);

    config(['mail.default' => 'postmark', 'mail.from.address' => 'hello@example.com']);
    expect(doctor()->mail()->status)->toBe(CheckResult::FAIL);

    config(['mail.from.address' => 'hello@socialflow.app', 'services.postmark.key' => null]);
    expect(doctor()->mail()->message)->toContain('POSTMARK');

    config(['services.postmark.key' => 'pm-token']);
    expect(doctor()->mail()->status)->toBe(CheckResult::PASS);
});

it('reaches gotenberg through its health endpoint', function () {
    config(['reports.pdf.driver' => 'gotenberg', 'reports.pdf.gotenberg_url' => 'http://gotenberg.test:3000']);

    Http::fakeSequence('gotenberg.test:3000/health')
        ->push(['status' => 'up'])
        ->push('', 503);

    expect(doctor()->pdf()->status)->toBe(CheckResult::PASS)
        ->and(doctor()->pdf()->status)->toBe(CheckResult::FAIL);
});

it('fails when the chrome binary is missing', function () {
    config(['reports.pdf.driver' => 'chrome', 'reports.pdf.chrome_path' => '/nonexistent/chrome']);

    expect(doctor()->pdf()->status)->toBe(CheckResult::FAIL);
});

it('fails when ffmpeg is missing', function () {
    $probe = Mockery::mock(VideoProbe::class);
    $probe->shouldReceive('binaries')->andReturn(null);
    app()->instance(VideoProbe::class, $probe);

    expect(doctor()->ffmpeg()->status)->toBe(CheckResult::FAIL);
});

it('reports missing PHP extensions', function () {
    $doctor = new class(app(VideoProbe::class)) extends Doctor
    {
        protected function extensionLoaded(string $extension): bool
        {
            return $extension !== 'intl';
        }
    };

    $result = $doctor->extensions();

    expect($result->status)->toBe(CheckResult::FAIL)->and($result->message)->toBe('Missing: intl');
});

it('needs a running Horizon', function () {
    $repo = Mockery::mock(MasterSupervisorRepository::class);
    $repo->shouldReceive('all')->andReturn([], [(object) ['status' => 'running']]);
    app()->instance(MasterSupervisorRepository::class, $repo);

    expect(doctor()->horizon()->status)->toBe(CheckResult::FAIL)
        ->and(doctor()->horizon()->status)->toBe(CheckResult::PASS);
});

it('needs a recent scheduler heartbeat', function () {
    expect(doctor()->scheduler()->status)->toBe(CheckResult::FAIL);

    Cache::put(Doctor::SCHEDULER_HEARTBEAT, now()->subMinutes(10)->timestamp);
    expect(doctor()->scheduler()->status)->toBe(CheckResult::FAIL);

    // The scheduled heartbeat writes it.
    $this->artisan('schedule:run')->assertSuccessful();
    expect(doctor()->scheduler()->status)->toBe(CheckResult::PASS);
});

it('prints a table and exits 1 when a check fails', function () {
    $connection = Mockery::mock();
    $connection->shouldReceive('ping')->andThrow(new RuntimeException('down'));
    Redis::shouldReceive('connection')->andReturn($connection);

    $this->artisan('app:doctor', ['--skip' => 'horizon,scheduler,pdf,ffmpeg'])
        ->expectsOutputToContain('Redis')
        ->expectsOutputToContain('FAIL')
        ->assertExitCode(1);
});

it('exits 0 when every check passes or warns, with JSON output', function () {
    $connection = Mockery::mock();
    $connection->shouldReceive('ping')->andReturn(true);
    Redis::shouldReceive('connection')->andReturn($connection);

    $this->artisan('app:doctor', ['--skip' => 'horizon,scheduler,pdf,ffmpeg,extensions', '--json' => true])
        ->expectsOutputToContain('"ok": true')
        ->assertExitCode(0);
});
