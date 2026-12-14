<?php

namespace App\Services\Social\Data;

use Carbon\CarbonImmutable;

final readonly class ConnectedAccount
{
    public function __construct(
        public string $externalId,
        public string $name,
        public ?string $avatar,
        public string $accessToken,
        public ?string $refreshToken,
        public ?CarbonImmutable $expiresAt,
    ) {}
}
