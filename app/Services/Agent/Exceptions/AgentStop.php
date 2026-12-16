<?php

namespace App\Services\Agent\Exceptions;

use RuntimeException;

/**
 * Ends an agent run from inside a tool (kill switch, anomaly, limits).
 * $reason is one of the AgentRun::STOP_* constants; $detail is a short,
 * generic explanation for the step log (never user or model text).
 */
class AgentStop extends RuntimeException
{
    public function __construct(public readonly string $reason, public readonly string $detail = '')
    {
        parent::__construct($detail !== '' ? $detail : "Agent run stopped ({$reason}).");
    }
}
