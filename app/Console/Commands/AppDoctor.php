<?php

namespace App\Console\Commands;

use App\Support\Doctor\CheckResult;
use App\Support\Doctor\Doctor;
use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;

#[Signature('app:doctor {--skip= : Comma separated check keys to skip (e.g. horizon,scheduler)} {--json : Print the results as JSON}')]
#[Description('Check that this server is ready to run SocialFlow (extensions, binaries, DB, Redis, storage, mail, workers, config)')]
class AppDoctor extends Command
{
    public function handle(Doctor $doctor): int
    {
        $skip = array_values(array_filter(array_map('trim', explode(',', (string) $this->option('skip')))));
        $results = $doctor->run($skip);
        $failed = collect($results)->contains(fn (CheckResult $r) => $r->failed());

        if ($this->option('json')) {
            $this->line((string) json_encode([
                'ok' => ! $failed,
                'checks' => array_map(fn (CheckResult $r) => [
                    'key' => $r->key,
                    'status' => $r->status,
                    'message' => $r->message,
                ], $results),
            ], JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES));

            return $failed ? self::FAILURE : self::SUCCESS;
        }

        $this->table(['Check', 'Status', 'Details'], array_map(fn (CheckResult $r) => [
            $r->label,
            match ($r->status) {
                CheckResult::PASS => '<fg=green>PASS</>',
                CheckResult::WARN => '<fg=yellow>WARN</>',
                default => '<fg=red>FAIL</>',
            },
            $r->message,
        ], $results));

        $failed
            ? $this->error('Some checks failed.')
            : $this->info('All required checks passed.');

        return $failed ? self::FAILURE : self::SUCCESS;
    }
}
