<?php

namespace App\Services\Social\Exceptions;

/**
 * The platform rejected the call because of a rate limit. Nothing was published.
 */
class RateLimitedException extends SocialProviderException
{
    public function __construct(public readonly int $retryAfter, string $message = 'Rate limited by the platform.')
    {
        parent::__construct($message);
    }
}
