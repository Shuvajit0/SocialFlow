<?php

namespace App\Jobs\Concerns;

/**
 * Long jobs (agent runs, PDF reports, data exports) go to the `redis-long`
 * queue connection, whose retry_after exceeds their timeout (config/queue.php).
 * Only when the default connection is redis: tests (sync) and other drivers
 * keep the default.
 */
trait RunsLong
{
    protected function onLongConnection(): void
    {
        if (config('queue.default') === 'redis') {
            $this->onConnection('redis-long');
        }
    }
}
