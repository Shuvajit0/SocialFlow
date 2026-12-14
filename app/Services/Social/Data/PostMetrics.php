<?php

namespace App\Services\Social\Data;

use Carbon\CarbonImmutable;

final readonly class PostMetrics
{
    public function __construct(
        public int $likes,
        public int $comments,
        public int $shares,
        public int $impressions,
        public int $reach,
        public int $clicks,
        public CarbonImmutable $capturedAt,
    ) {}

    /**
     * @return array<string, int|string>
     */
    public function toArray(): array
    {
        return [
            'likes' => $this->likes,
            'comments' => $this->comments,
            'shares' => $this->shares,
            'impressions' => $this->impressions,
            'reach' => $this->reach,
            'clicks' => $this->clicks,
            'captured_at' => $this->capturedAt->toIso8601String(),
        ];
    }
}
