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
     * A fixed period of local days [startLocal, endLocal) (a report week or
     * month), read as of `$now`. The previous period is given explicitly (the
     * week or calendar month before), and is read as of now − (start −
     * previousStart), so a post at the same position in either period is
     * read at the same age.
     */
    public static function between(
        CarbonInterface $startLocal,
        CarbonInterface $endLocal,
        CarbonInterface $previousStartLocal,
        string $timezone,
        ?CarbonInterface $now = null,
    ): self {
        $start = CarbonImmutable::parse($startLocal->format('Y-m-d'), $timezone)->startOfDay();
        $end = CarbonImmutable::parse($endLocal->format('Y-m-d'), $timezone)->startOfDay();
        $previousStart = CarbonImmutable::parse($previousStartLocal->format('Y-m-d'), $timezone)->startOfDay();
        $now = CarbonImmutable::instance($now ?? CarbonImmutable::now())->utc();

        return new self(
            days: (int) round($start->diffInDays($end)),
            timezone: $timezone,
            start: $start->utc(),
            end: $end->utc(),
            previousStart: $previousStart->utc(),
            previousEnd: $start->utc(),
            now: $now,
            previousAsOf: $now->subSeconds((int) $previousStart->diffInSeconds($start)),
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
        $last = $this->localDate($this->end->subSecond());
        $dates = [];

        for ($day = $first; $day->toDateString() <= $last; $day = $day->addDay()) {
            $dates[] = $day->toDateString();
        }

        return $dates;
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
