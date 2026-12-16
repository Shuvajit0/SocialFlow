<?php

namespace App\Enums;

enum AgentRunStatus: string
{
    case Queued = 'queued';
    case Running = 'running';
    case Completed = 'completed';
    case Failed = 'failed';
    /** Stopped by the anomaly guard; admins were alerted. */
    case Paused = 'paused';
    /** Stopped by the kill switch (workspace pause or global disable). */
    case Cancelled = 'cancelled';

    public function isActive(): bool
    {
        return $this === self::Queued || $this === self::Running;
    }

    /**
     * @return array<int, self>
     */
    public static function active(): array
    {
        return [self::Queued, self::Running];
    }

    public function label(): string
    {
        return match ($this) {
            self::Queued => 'Queued',
            self::Running => 'Running',
            self::Completed => 'Completed',
            self::Failed => 'Failed',
            self::Paused => 'Paused',
            self::Cancelled => 'Cancelled',
        };
    }
}
