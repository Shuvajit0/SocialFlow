<?php

namespace App\Services\Agent\Exceptions;

use RuntimeException;

/**
 * Agent mode can't start: not on the plan, paused or globally disabled.
 */
class AgentUnavailable extends RuntimeException
{
    public function __construct(string $message, public readonly int $status = 403)
    {
        parent::__construct($message);
    }
}
