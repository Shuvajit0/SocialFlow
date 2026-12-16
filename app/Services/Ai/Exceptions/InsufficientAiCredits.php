<?php

namespace App\Services\Ai\Exceptions;

use RuntimeException;

/**
 * The reservation did not fit in this month's balance.
 */
class InsufficientAiCredits extends RuntimeException
{
    public function __construct(public readonly int $needed, public readonly int $remaining)
    {
        parent::__construct('Not enough AI credits.');
    }
}
