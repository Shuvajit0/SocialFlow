<?php

namespace App\Support\Doctor;

use App\Services\Media\VideoProbe;
use App\Services\Reports\Pdf\ChromePdfRenderer;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Redis;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Laravel\Horizon\Contracts\MasterSupervisorRepository;
use Throwable;

/**
 * The server checks behind `php artisan app:doctor` (docs/DEPLOY.md,
 * "Verify"). Every check returns a CheckResult and never throws. Checks that
 * only matter on a deployed server (debug, https, real mail) fail on
 * production / staging and only warn elsewhere.
 */
class Doctor
{
    /** Written every minute by the scheduler (routes/console.php). */
    public const SCHEDULER_HEARTBEAT = 'doctor:scheduler-heartbeat';

    /** PHP extensions the app needs (docs/DEPLOY.md, "PHP"). */
    public const EXTENSIONS = ['bcmath', 'pdo_pgsql', 'redis', 'gd', 'intl', 'mbstring', 'zip', 'fileinfo', 'curl'];

    public function __construct(protected VideoProbe $probe) {}

    /**
     * @return array<string, callable(): CheckResult>
     */
    public function checks(): array
    {
        return [
            'extensions' => $this->extensions(...),
            'app-key' => $this->appKey(...),
            'debug' => $this->debug(...),
            'https' => $this->https(...),
            'database' => $this->database(...),
            'redis' => $this->redis(...),
            'storage' => $this->storage(...),
            'ffmpeg' => $this->ffmpeg(...),
            'pdf' => $this->pdf(...),
            'mail' => $this->mail(...),
            'horizon' => $this->horizon(...),
            'scheduler' => $this->scheduler(...),
            'sentry' => $this->sentry(...),
        ];
    }

    /**
     * @param  list<string>  $skip
     * @return list<CheckResult>
     */
    public function run(array $skip = []): array
    {
        $results = [];

        foreach ($this->checks() as $key => $check) {
            if (in_array($key, $skip, true)) {
                continue;
            }

            try {
                $results[] = $check();
            } catch (Throwable $e) {
                $results[] = CheckResult::fail($key, $key, 'Check crashed: '.class_basename($e));
            }
        }

        return $results;
    }

    public function extensions(): CheckResult
    {
        $missing = array_values(array_filter(self::EXTENSIONS, fn (string $ext) => ! $this->extensionLoaded($ext)));

        return $missing === []
            ? CheckResult::pass('extensions', 'PHP extensions', implode(', ', self::EXTENSIONS))
            : CheckResult::fail('extensions', 'PHP extensions', 'Missing: '.implode(', ', $missing));
    }

    protected function extensionLoaded(string $extension): bool
    {
        return extension_loaded($extension);
    }

    public function appKey(): CheckResult
    {
        return filled(config('app.key'))
            ? CheckResult::pass('app-key', 'APP_KEY')
            : CheckResult::fail('app-key', 'APP_KEY', 'Not set: run php artisan key:generate.');
    }

    public function debug(): CheckResult
    {
        if (! config('app.debug')) {
            return CheckResult::pass('debug', 'APP_DEBUG', 'false');
        }

        return $this->deployed()
            ? CheckResult::fail('debug', 'APP_DEBUG', 'true on '.app()->environment().': set APP_DEBUG=false.')
            : CheckResult::warn('debug', 'APP_DEBUG', 'true (fine locally, never on a server).');
    }

    public function https(): CheckResult
    {
        $url = (string) config('app.url');

        if (str_starts_with($url, 'https://')) {
            return CheckResult::pass('https', 'APP_URL https', $url);
        }

        $message = "APP_URL is {$url}: email links, signed URLs and List-Unsubscribe need https.";

        return $this->deployed()
            ? CheckResult::fail('https', 'APP_URL https', $message)
            : CheckResult::warn('https', 'APP_URL https', $message);
    }

    public function database(): CheckResult
    {
        try {
            DB::select('select 1');

            return CheckResult::pass('database', 'Database', DB::connection()->getDriverName());
        } catch (Throwable $e) {
            return CheckResult::fail('database', 'Database', 'Unreachable ('.class_basename($e).').');
        }
    }

    public function redis(): CheckResult
    {
        try {
            Redis::connection()->ping();

            return CheckResult::pass('redis', 'Redis');
        } catch (Throwable $e) {
            return CheckResult::fail('redis', 'Redis', 'Unreachable ('.class_basename($e).').');
        }
    }

    /**
     * Write, read back and delete a random file on the media disk (R2 in
     * production): proves credentials, bucket and permissions.
     */
    public function storage(): CheckResult
    {
        $disk = (string) config('media.disk');
        $path = 'doctor/'.Str::uuid().'.txt';
        $body = Str::random(32);

        try {
            $storage = Storage::disk($disk);
            $storage->put($path, $body);
            $read = $storage->get($path);
            $storage->delete($path);

            if ($read !== $body) {
                return CheckResult::fail('storage', "Media disk ({$disk})", 'Read back different content.');
            }

            if ($this->deployed() && config("filesystems.disks.{$disk}.driver") === 'local') {
                return CheckResult::warn('storage', "Media disk ({$disk})", 'Local disk on a server: web and workers must share it; use r2.');
            }

            return CheckResult::pass('storage', "Media disk ({$disk})", 'write / read / delete ok');
        } catch (Throwable $e) {
            return CheckResult::fail('storage', "Media disk ({$disk})", 'Write / read failed ('.class_basename($e).').');
        }
    }

    public function ffmpeg(): CheckResult
    {
        $binaries = $this->probe->binaries();

        return $binaries !== null
            ? CheckResult::pass('ffmpeg', 'ffmpeg / ffprobe', $binaries['ffmpeg'])
            : CheckResult::fail('ffmpeg', 'ffmpeg / ffprobe', 'Not found: apt install ffmpeg (video uploads stay unprocessed).');
    }

    public function pdf(): CheckResult
    {
        $driver = (string) config('reports.pdf.driver');

        if ($driver === 'gotenberg') {
            $url = rtrim((string) config('reports.pdf.gotenberg_url'), '/');

            try {
                $response = Http::timeout(5)->get($url.'/health');

                return $response->successful()
                    ? CheckResult::pass('pdf', 'PDF engine (gotenberg)', $url)
                    : CheckResult::fail('pdf', 'PDF engine (gotenberg)', "Health check returned {$response->status()}.");
            } catch (Throwable $e) {
                return CheckResult::fail('pdf', 'PDF engine (gotenberg)', "Unreachable at {$url}.");
            }
        }

        if ($driver === 'chrome') {
            $binary = ChromePdfRenderer::findBinary(config('reports.pdf.chrome_path'));

            return $binary !== null
                ? CheckResult::pass('pdf', 'PDF engine (chrome)', $binary)
                : CheckResult::fail('pdf', 'PDF engine (chrome)', 'No Chrome / Chromium found: set REPORTS_CHROME_PATH or use gotenberg.');
        }

        return $this->deployed()
            ? CheckResult::fail('pdf', "PDF engine ({$driver})", 'Use gotenberg (or chrome) on a server.')
            : CheckResult::warn('pdf', "PDF engine ({$driver})", 'Test driver.');
    }

    public function mail(): CheckResult
    {
        $mailer = (string) config('mail.default');
        $from = (string) config('mail.from.address');

        $problem = match (true) {
            in_array($mailer, ['log', 'array'], true) => "MAIL_MAILER={$mailer} sends nothing.",
            $from === '' || str_ends_with($from, '@example.com') => 'MAIL_FROM_ADDRESS is not set to your domain.',
            $mailer === 'postmark' && blank(config('services.postmark.key')) => 'POSTMARK_API_KEY is empty.',
            $mailer === 'smtp' && blank(config('mail.mailers.smtp.host')) => 'MAIL_HOST is empty.',
            default => null,
        };

        if ($problem === null) {
            return CheckResult::pass('mail', 'Mail', "{$mailer}, from {$from}");
        }

        return $this->deployed()
            ? CheckResult::fail('mail', 'Mail', $problem)
            : CheckResult::warn('mail', 'Mail', $problem);
    }

    public function horizon(): CheckResult
    {
        try {
            $masters = app(MasterSupervisorRepository::class)->all();
        } catch (Throwable $e) {
            return CheckResult::fail('horizon', 'Queue workers (Horizon)', 'Cannot read Horizon state ('.class_basename($e).').');
        }

        if ($masters === []) {
            return CheckResult::fail('horizon', 'Queue workers (Horizon)', 'Not running: start the Horizon daemon (deploy/supervisor/horizon.conf).');
        }

        $paused = collect($masters)->filter(fn ($m) => ($m->status ?? null) === 'paused')->count();

        return $paused > 0
            ? CheckResult::warn('horizon', 'Queue workers (Horizon)', "{$paused} paused: php artisan horizon:continue")
            : CheckResult::pass('horizon', 'Queue workers (Horizon)', count($masters).' running');
    }

    public function scheduler(): CheckResult
    {
        try {
            $beat = Cache::get(self::SCHEDULER_HEARTBEAT);
        } catch (Throwable $e) {
            return CheckResult::fail('scheduler', 'Scheduler (cron)', 'Cache unreachable ('.class_basename($e).').');
        }

        if ($beat === null) {
            return CheckResult::fail('scheduler', 'Scheduler (cron)', 'No heartbeat: add the schedule:run cron (deploy/cron).');
        }

        $age = now()->timestamp - (int) $beat;

        return $age <= 180
            ? CheckResult::pass('scheduler', 'Scheduler (cron)', "last run {$age}s ago")
            : CheckResult::fail('scheduler', 'Scheduler (cron)', "Last run {$age}s ago: is the cron running?");
    }

    public function sentry(): CheckResult
    {
        return filled(config('sentry.dsn'))
            ? CheckResult::pass('sentry', 'Sentry', 'DSN set')
            : CheckResult::warn('sentry', 'Sentry', 'SENTRY_LARAVEL_DSN not set: errors are only in the log.');
    }

    protected function deployed(): bool
    {
        return app()->environment(['production', 'staging']);
    }
}
