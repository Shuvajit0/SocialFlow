<?php

namespace App\Support\Doctor;

/**
 * One line of `php artisan app:doctor`.
 */
final readonly class CheckResult
{
    public const PASS = 'pass';

    public const WARN = 'warn';

    public const FAIL = 'fail';

    public function __construct(
        public string $key,
        public string $label,
        public string $status,
        public string $message = '',
    ) {}

    public static function pass(string $key, string $label, string $message = ''): self
    {
        return new self($key, $label, self::PASS, $message);
    }

    public static function warn(string $key, string $label, string $message): self
    {
        return new self($key, $label, self::WARN, $message);
    }

    public static function fail(string $key, string $label, string $message): self
    {
        return new self($key, $label, self::FAIL, $message);
    }

    public function failed(): bool
    {
        return $this->status === self::FAIL;
    }
}
