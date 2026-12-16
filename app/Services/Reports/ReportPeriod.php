<?php

namespace App\Services\Reports;

use Carbon\CarbonImmutable;

/**
 * One report period in local days [start, end), the period it is compared
 * with (starting at previousStart, ending at start), and for a scheduled
 * report its idempotency key and send time.
 */
final readonly class ReportPeriod
{
    public function __construct(
        public CarbonImmutable $start,
        public CarbonImmutable $end,
        public CarbonImmutable $previousStart,
        public string $timezone,
        public ?string $key = null,
        public ?CarbonImmutable $sendAt = null,
    ) {}
}
