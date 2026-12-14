<?php

namespace App\Services\Social;

use App\Services\Social\Data\PublishResult;

/**
 * In-memory record of what the FakeProvider did (a singleton for the process).
 * It mimics a platform-side idempotency key store and lets tests count calls.
 */
class FakeProviderState
{
    /** @var array<int, array{platform: string, target_id: int, job_uuid: string|null}> */
    public array $publishes = [];

    /** Every publish() invocation, including idempotent replays and failures. */
    public int $publishCalls = 0;

    /** @var array<int, int> Channel IDs, one entry per refreshToken() call. */
    public array $refreshes = [];

    /** @var array<string, PublishResult> */
    protected array $byIdempotencyKey = [];

    /** Keeps a long-running fake worker from growing without bound. */
    protected const MAX_ENTRIES = 1000;

    public function recordPublish(string $platform, int $targetId, ?string $jobUuid, PublishResult $result): void
    {
        if (count($this->publishes) >= self::MAX_ENTRIES) {
            array_shift($this->publishes);
            array_shift($this->byIdempotencyKey);
        }

        $this->publishes[] = ['platform' => $platform, 'target_id' => $targetId, 'job_uuid' => $jobUuid];

        if ($jobUuid !== null) {
            $this->byIdempotencyKey[$platform.':'.$jobUuid] = $result;
        }
    }

    public function previousResult(string $platform, ?string $jobUuid): ?PublishResult
    {
        return $jobUuid === null ? null : ($this->byIdempotencyKey[$platform.':'.$jobUuid] ?? null);
    }

    public function recordRefresh(int $channelId): void
    {
        if (count($this->refreshes) >= self::MAX_ENTRIES) {
            array_shift($this->refreshes);
        }

        $this->refreshes[] = $channelId;
    }

    public function publishCount(?int $targetId = null): int
    {
        return count(array_filter(
            $this->publishes,
            fn (array $p) => $targetId === null || $p['target_id'] === $targetId,
        ));
    }

    public function refreshCount(?int $channelId = null): int
    {
        return count(array_filter(
            $this->refreshes,
            fn (int $id) => $channelId === null || $id === $channelId,
        ));
    }

    public function reset(): void
    {
        $this->publishes = [];
        $this->publishCalls = 0;
        $this->refreshes = [];
        $this->byIdempotencyKey = [];
    }
}
