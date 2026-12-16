<?php

namespace App\Services\Ai\Exceptions;

use RuntimeException;

/**
 * The provider failed or answered with nothing usable. Credits were refunded.
 * The message is generic on purpose: never the provider's body.
 */
class AiUnavailable extends RuntimeException
{
    public function __construct(?\Throwable $previous = null)
    {
        parent::__construct('AI is unavailable right now; no credits were used. Please try again.', 0, $previous);
    }
}
