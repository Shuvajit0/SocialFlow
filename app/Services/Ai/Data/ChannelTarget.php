<?php

namespace App\Services\Ai\Data;

use App\Models\Channel;
use App\Services\Social\Data\ProviderLimits;

/**
 * A channel the AI writes for: its platform and text limit (from the
 * provider's limits(), the same rules PostValidator uses).
 */
final readonly class ChannelTarget
{
    public function __construct(
        public int $id,
        public string $provider,
        public string $platform,
        public ProviderLimits $limits,
    ) {}

    public static function from(Channel $channel, ProviderLimits $limits): self
    {
        return new self($channel->id, $channel->provider->value, $channel->provider->name, $limits);
    }

    public function isXWeighted(): bool
    {
        return $this->limits->lengthCounter === ProviderLimits::LENGTH_X_WEIGHTED;
    }
}
