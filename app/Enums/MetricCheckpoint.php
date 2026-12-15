<?php

namespace App\Enums;

use Carbon\CarbonImmutable;
use DateTimeInterface;

/**
 * When a published post's metrics are snapshotted (docs/PLAN.md: 1h, 24h
 * and 7d after publishing).
 */
enum MetricCheckpoint: string
{
    case OneHour = '1h';
    case OneDay = '24h';
    case OneWeek = '7d';

    public function hours(): int
    {
        return match ($this) {
            self::OneHour => 1,
            self::OneDay => 24,
            self::OneWeek => 24 * 7,
        };
    }

    /**
     * The time this checkpoint is due for a post published at $publishedAt.
     * Also the snapshot's `bucket_at` (the dedup key).
     */
    public function dueAt(DateTimeInterface $publishedAt): CarbonImmutable
    {
        return CarbonImmutable::instance($publishedAt)->utc()->startOfSecond()->addHours($this->hours());
    }
}
