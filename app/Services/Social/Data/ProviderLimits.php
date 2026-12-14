<?php

namespace App\Services\Social\Data;

final readonly class ProviderLimits
{
    public function __construct(
        public int $maxCharacters,
        public ?int $postsPer24h = null,
        public bool $requiresMedia = false,
    ) {}
}
