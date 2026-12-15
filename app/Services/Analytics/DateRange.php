<?php

namespace App\Services\Analytics;

use Carbon\CarbonImmutable;
use Carbon\CarbonInterface;

/**
 * A dashboard period in the user's timezone: today plus the previous
 * `days − 1` local days, as a UTC half-open interval [start, end), and the
 * previous period of the same length right before it.
 *
 * `previousAsOf` is "now − days": the previous period's posts are read as
 * they looked then, so both periods compare posts of the same age.
 */
final readonly class DateRange
{
    public const ALLOWED_DAYS = [7, 30, 90];

    private function __construct(
        public int $days,
        public string $timezone,
        public CarbonImmutable $start,
        public CarbonImmutable $end,
        public CarbonImmutable $previousStart,
        public CarbonImmutable $previousEnd,
        public CarbonImmutable $now,
        public CarbonImmutable $previousAsOf,
    ) {}

    public static function forDays(int $days, string $timezone, ?CarbonInterface $now = null): self
    {
        $now = CarbonImmutable::instance($now ?? CarbonImmutable::now())->utc();
        $todayLocal = $now->setTimezone($timezone)->startOfDay();
        $startLocal = $todayLocal->subDays($days - 1);
        $endLocal = $todayLocal->addDay();
        $previousStartLocal = $startLocal->subDays($days);

        return new self(
            days: $days,
            timezone: $timezone,
            start: $startLocal->utc(),
            end: $endLocal->utc(),
            previousStart: $previousStartLocal->utc(),
            previousEnd: $startLocal->utc(),
            now: $now,
            previousAsOf: $now->subDays($days),
        );
    }

    /**
     * Local dates ("Y-m-d") of the current period, oldest first.
     *
     * @return array<int, string>
     */
    public function localDates(): array
    {
        $first = $this->start->setTimezone($this->timezone);

        return array_map(fn (int $i) => $first->addDays($i)->toDateString(), range(0, $this->days - 1));
    }

    public function localDate(CarbonInterface $moment): string
    {
        return CarbonImmutable::instance($moment)->setTimezone($this->timezone)->toDateString();
    }

    /**
     * @return array<string, int|string>
     */
    public function toArray(): array
    {
        return [
            'days' => $this->days,
            'timezone' => $this->timezone,
            'start' => $this->localDate($this->start),
            'end' => $this->localDate($this->end->subSecond()),
            'previous_start' => $this->localDate($this->previousStart),
            'previous_end' => $this->localDate($this->previousEnd->subSecond()),
        ];
    }
}
