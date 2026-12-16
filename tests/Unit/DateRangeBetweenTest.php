<?php

use App\Services\Analytics\DateRange;
use Carbon\CarbonImmutable;

it('covers a fixed week and compares it with the week before, read at the same age', function () {
    $now = CarbonImmutable::parse('2026-12-14 03:00', 'UTC'); // Monday 09:00 in Dhaka
    $range = DateRange::between(
        CarbonImmutable::parse('2026-12-07'),
        CarbonImmutable::parse('2026-12-14'),
        CarbonImmutable::parse('2026-11-30'),
        'Asia/Dhaka',
        $now,
    );

    expect($range->toArray())->toMatchArray([
        'days' => 7, 'start' => '2026-12-07', 'end' => '2026-12-13',
        'previous_start' => '2026-11-30', 'previous_end' => '2026-12-06',
    ])
        ->and($range->start->toIso8601String())->toBe('2026-12-06T18:00:00+00:00')
        ->and($range->previousAsOf->equalTo($now->subDays(7)))->toBeTrue()
        ->and($range->localDates())->toHaveCount(7);
});

it('compares calendar months of different lengths by their start offset', function () {
    $now = CarbonImmutable::parse('2027-03-01 09:00', 'UTC');
    $range = DateRange::between(
        CarbonImmutable::parse('2027-02-01'),
        CarbonImmutable::parse('2027-03-01'),
        CarbonImmutable::parse('2027-01-01'),
        'UTC',
        $now,
    );

    // February (28 days) vs January (31 days): January is read 31 days
    // earlier, so a post on Jan 5 and one on Feb 5 are the same age.
    expect($range->days)->toBe(28)
        ->and($range->localDates())->toHaveCount(28)
        ->and($range->toArray()['previous_end'])->toBe('2027-01-31')
        ->and($range->previousAsOf->equalTo($now->subDays(31)))->toBeTrue();
});

it('keeps local midnights across a DST change', function () {
    $range = DateRange::between(
        CarbonImmutable::parse('2027-03-08'),
        CarbonImmutable::parse('2027-03-15'),
        CarbonImmutable::parse('2027-03-01'),
        'America/New_York',
        CarbonImmutable::parse('2027-03-15 14:00', 'UTC'),
    );

    expect($range->localDates())->toBe(['2027-03-08', '2027-03-09', '2027-03-10', '2027-03-11', '2027-03-12', '2027-03-13', '2027-03-14'])
        ->and($range->end->setTimezone('America/New_York')->format('H:i'))->toBe('00:00');
});
