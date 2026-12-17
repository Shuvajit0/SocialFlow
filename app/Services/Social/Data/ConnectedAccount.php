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
        // The platform user who authorized (e.g. the Facebook user behind a
        // Page): Meta's data deletion callback looks channels up by it.
        public ?string $providerUserId = null,
    ) {}
}
