<?php

namespace App\Services\Reports;

use App\Support\ReportSchedule;
use Carbon\CarbonImmutable;
use Carbon\CarbonInterface;

/**
 * Scheduled report periods, in the workspace owner's timezone.
 *
 * Weekly: sent on the week's first day (saturday | sunday | monday) at
 * reports.schedule.send_hour; covers the 7 local days before it. Key
 * "weekly:{period start}".
 *
 * Monthly: sent on the 1st at send_hour; covers the previous calendar month,
 * compared with the month before it. Key "monthly:{Y-m}".
 */
class ReportPeriods
{
    private const DAY_NUMBERS = ['sunday' => CarbonInterface::SUNDAY, 'monday' => CarbonInterface::MONDAY, 'saturday' => CarbonInterface::SATURDAY];

    /**
     * The first day of the week for a timezone: exact entry, then the longest
     * matching prefix in reports.week_start.timezones, then the default.
     */
    public static function defaultWeekStart(?string $timezone): string
    {
        $map = (array) config('reports.week_start.timezones', []);
        $default = (string) config('reports.week_start.default', 'monday');
        $timezone = (string) $timezone;

        if (isset($map[$timezone]) && ! str_ends_with($timezone, '/')) {
            return $map[$timezone];
        }

        $best = null;

        foreach ($map as $prefix => $day) {
            if (str_ends_with($prefix, '/') && str_starts_with($timezone, $prefix) && ($best === null || strlen($prefix) > strlen($best))) {
                $best = $prefix;
            }
        }

        $day = $best === null ? $default : $map[$best];

        return in_array($day, ReportSchedule::WEEK_STARTS, true) ? $day : 'monday';
    }

    public static function weekStartFor(ReportSchedule $schedule, ?string $timezone): string
    {
        return $schedule->weekStartsOn ?? self::defaultWeekStart($timezone);
    }

    /**
     * The latest period whose send time is ≤ now (null when the schedule is off).
     */
    public function latest(ReportSchedule $schedule, string $timezone, ?CarbonInterface $now = null): ?ReportPeriod
    {
        $nowLocal = CarbonImmutable::instance($now ?? CarbonImmutable::now())->setTimezone($timezone);
        $hour = (int) config('reports.schedule.send_hour', 9);

        return match ($schedule->frequency) {
            'weekly' => $this->latestWeekly(self::weekStartFor($schedule, $timezone), $nowLocal, $hour, $timezone),
            'monthly' => $this->latestMonthly($nowLocal, $hour, $timezone),
            default => null,
        };
    }

    /**
     * The latest period, only while it is due: sent at or after its send time
     * and less than reports.schedule.grace_hours later.
     */
    public function due(ReportSchedule $schedule, string $timezone, ?CarbonInterface $now = null): ?ReportPeriod
    {
        $now = CarbonImmutable::instance($now ?? CarbonImmutable::now());
        $period = $this->latest($schedule, $timezone, $now);

        if ($period === null || $period->sendAt === null) {
            return null;
        }

        $grace = (int) config('reports.schedule.grace_hours', 24);

        return $now->lessThan($period->sendAt->addHours($grace)) ? $period : null;
    }

    protected function latestWeekly(string $weekStart, CarbonImmutable $nowLocal, int $hour, string $timezone): ReportPeriod
    {
        $dayNumber = self::DAY_NUMBERS[$weekStart];
        $daysBack = ($nowLocal->dayOfWeek - $dayNumber + 7) % 7;
        $sendDay = $nowLocal->startOfDay()->subDays($daysBack);

        if ($nowLocal->lessThan($sendDay->setTime($hour, 0))) {
            $sendDay = $sendDay->subWeek();
        }

        $start = $sendDay->subDays(7);

        return new ReportPeriod(
            start: $start,
            end: $sendDay,
            previousStart: $start->subDays(7),
            timezone: $timezone,
            key: 'weekly:'.$start->toDateString(),
            sendAt: $sendDay->setTime($hour, 0)->utc(),
        );
    }

    protected function latestMonthly(CarbonImmutable $nowLocal, int $hour, string $timezone): ReportPeriod
    {
        $sendDay = $nowLocal->startOfMonth();

        if ($nowLocal->lessThan($sendDay->setTime($hour, 0))) {
            $sendDay = $sendDay->subMonthNoOverflow();
        }

        $start = $sendDay->subMonthNoOverflow();

        return new ReportPeriod(
            start: $start,
            end: $sendDay,
            previousStart: $start->subMonthNoOverflow(),
            timezone: $timezone,
            key: 'monthly:'.$start->format('Y-m'),
            sendAt: $sendDay->setTime($hour, 0)->utc(),
        );
    }
}
