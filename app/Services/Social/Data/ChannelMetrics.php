<?php

namespace App\Services\Social\Data;

use Carbon\CarbonImmutable;

final readonly class ChannelMetrics
{
    public function __construct(
        public int $followers,
        public int $impressions,
        public CarbonImmutable $capturedAt,
    ) {}

    /**
     * @return array<string, int|string>
     */
    public function toArray(): array
    {
        return [
            'followers' => $this->followers,
            'impressions' => $this->impressions,
            'captured_at' => $this->capturedAt->toIso8601String(),
        ];
    }
}
