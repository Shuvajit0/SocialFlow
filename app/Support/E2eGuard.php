<?php

namespace App\Support;

use RuntimeException;

/**
 * Refuses anything e2e-destructive (migrate:fresh, E2eSeeder) unless the app
 * really runs the throwaway e2e setup: APP_ENV=e2e, a sqlite connection, and
 * a database file inside storage/e2e/. Protects local and production data.
 */
class E2eGuard
{
    /**
     * @throws RuntimeException
     */
    public static function assertSafe(): void
    {
        $connection = (string) config('database.default');
        $reason = static::reason((string) app()->environment(), (array) config("database.connections.{$connection}", []));

        if ($reason !== null) {
            throw new RuntimeException("Refusing to run e2e setup: {$reason}");
        }
    }

    /**
     * Why the given environment is unsafe, or null when it is safe.
     *
     * @param  array<string, mixed>  $connection
     */
    public static function reason(string $environment, array $connection): ?string
    {
        if ($environment !== 'e2e') {
            return "APP_ENV is [{$environment}], expected [e2e].";
        }

        if (($connection['driver'] ?? null) !== 'sqlite') {
            return 'the database connection must be sqlite.';
        }

        $path = (string) ($connection['database'] ?? '');

        if ($path === '' || str_contains($path, ':memory:') || str_starts_with($path, 'file:')) {
            return 'the sqlite database must be a file inside storage/e2e/.';
        }

        if (! str_starts_with($path, '/')) {
            $path = base_path($path);
        }

        // The file may not exist yet: resolve its directory instead (also undoes "..").
        $dir = realpath(dirname($path));
        $allowed = realpath(storage_path('e2e'));

        if ($dir === false || $allowed === false || $dir !== $allowed) {
            return "the sqlite database [{$path}] is not inside storage/e2e/.";
        }

        return null;
    }

    /**
     * Absolute path of the (verified) e2e sqlite file.
     */
    public static function databasePath(): string
    {
        static::assertSafe();

        $path = (string) config('database.connections.'.config('database.default').'.database');

        return str_starts_with($path, '/') ? $path : base_path($path);
    }
}
