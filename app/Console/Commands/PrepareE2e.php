<?php

namespace App\Console\Commands;

use App\Support\E2eGuard;
use Database\Seeders\E2eSeeder;
use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;
use RuntimeException;

/**
 * Fresh database + E2eSeeder for the Playwright suite. Checks E2eGuard before
 * touching anything, so it can never wipe a local or production database.
 */
#[Signature('e2e:prepare')]
#[Description('Reset the e2e sqlite database and seed it (APP_ENV=e2e only)')]
class PrepareE2e extends Command
{
    public function handle(): int
    {
        try {
            $path = E2eGuard::databasePath();
        } catch (RuntimeException $e) {
            $this->error($e->getMessage());

            return self::FAILURE;
        }

        if (! file_exists($path)) {
            touch($path);
        }

        // Also resets the login rate limiter between runs (file cache).
        $this->call('cache:clear');

        return $this->call('migrate:fresh', [
            '--seed' => true,
            '--seeder' => E2eSeeder::class,
            '--force' => true,
        ]);
    }
}
